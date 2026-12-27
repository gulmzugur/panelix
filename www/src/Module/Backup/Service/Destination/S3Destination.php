<?php

declare(strict_types=1);

namespace App\Module\Backup\Service\Destination;

use App\Module\Backup\Entity\BackupPlan;
use App\Module\Backup\Service\ArchiveName;
use App\Module\Backup\Service\Archiver;
use App\Module\Site\Entity\Domain;
use App\Shared\Service\Crypto;
use App\Shared\System\Command;
use App\Shared\System\CommandExecutor;

class S3Destination
{
    public function __construct(private CommandExecutor $commandExecutor = new CommandExecutor())
    {
    }

    public function upload(BackupPlan $plan, string $file): void
    {
        if ($file !== Archiver::BACKUP_DIRECTORY.'/'.basename($file)
            || !preg_match('/^[a-zA-Z0-9_.-]+\.tar\.gz$/D', basename($file))) {
            throw new \InvalidArgumentException('Geçersiz yedek.');
        }

        // Only the local file reader needs privilege. Keep credentials and HTTP outside sudo.
        $script = <<<'PHP'
            $file = $argv[1];
            if (!is_file($file) || is_link($file)) exit(1);
            echo filesize($file).' '.hash_file('sha256', $file);
            PHP;
        $command = new Command();
        $command->setName('BackupS3File');
        $command->setCommand('/usr/bin/sudo -n /usr/bin/php -r '.escapeshellarg($script).' -- '.escapeshellarg($file));
        $this->commandExecutor->execute($command, 3600);
        if (!preg_match('/^([1-9]\d*) ([a-f0-9]{64})$/D', (string)$command->output(), $metadata)) {
            throw new \RuntimeException('Yedek okunamadı.');
        }

        $key = $this->objectPrefix($plan).basename($file);
        $signed = $this->sign($plan, 'PUT', $key, $metadata[2]);
        $reader = proc_open(['/usr/bin/sudo', '-n', '/bin/cat', '--', $file], [
            0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w'],
        ], $pipes);
        if (!is_resource($reader)) {
            throw new \RuntimeException('Yedek okunamadı.');
        }
        try {
            $this->request($signed, [
                CURLOPT_UPLOAD => true, CURLOPT_INFILE => $pipes[1], CURLOPT_INFILESIZE => (int)$metadata[1],
                CURLOPT_TIMEOUT => 3600,
            ]);
        } finally {
            fclose($pipes[1]);
            $exit = proc_close($reader);
        }
        if ($exit !== 0) {
            throw new \RuntimeException('Yedek eksik okundu.');
        }
    }

    public function applyRetention(BackupPlan $plan, Domain $domain): void
    {
        if ($plan->keepRemote() <= 0) {
            return;
        }

        $directory = $this->objectPrefix($plan);
        $keys = $this->listObjects($plan, $directory.ArchiveName::prefix($domain));
        $expired = ArchiveName::expired($domain, $keys, $plan->keepRemote(), $directory);
        foreach (array_chunk($expired, 1000) as $batch) {
            $this->deleteObjects($plan, $batch);
        }
    }

    public function listObjects(BackupPlan $plan, string $prefix): array
    {
        $keys = [];
        $query = ['list-type' => '2', 'prefix' => $prefix, 'max-keys' => '1000'];
        $seen = [];
        do {
            $signed = $this->sign($plan, 'GET', '', hash('sha256', ''), [], $query);
            $result = $this->xml($this->request($signed), 'ListBucketResult');
            foreach ($result->Contents as $item) {
                $key = (string)$item->Key;
                if (!str_starts_with($key, $prefix)) {
                    throw new \RuntimeException('S3 nesne kapsamı hatalı.');
                }
                $keys[] = $key;
            }
            if ((string)$result->IsTruncated !== 'true') {
                return $keys;
            }
            $next = (string)$result->NextContinuationToken;
            if ($next === '' || isset($seen[$next])) {
                throw new \RuntimeException('S3 listesi tamamlanamadı.');
            }
            $seen[$next] = true;
            $query['continuation-token'] = $next;
        } while (true);
    }

    private function deleteObjects(BackupPlan $plan, array $keys): void
    {
        $body = '<?xml version="1.0" encoding="UTF-8"?><Delete>';
        foreach ($keys as $key) {
            $body .= '<Object><Key>'.htmlspecialchars($key, ENT_XML1).'</Key></Object>';
        }
        $body .= '</Delete>';
        $signed = $this->sign($plan, 'POST', '', hash('sha256', $body), [
            'Content-MD5' => base64_encode(md5($body, true)), 'Content-Type' => 'application/xml',
        ], ['delete' => '']);
        $result = $this->xml($this->request($signed, [CURLOPT_POSTFIELDS => $body]), 'DeleteResult');
        $deleted = [];
        foreach ($result->Deleted as $item) {
            $deleted[] = (string)$item->Key;
        }
        if (isset($result->Error) || array_diff($keys, $deleted)) {
            throw new \RuntimeException('S3 saklama kuralı uygulanamadı.');
        }
    }

    private function xml(string $body, string $expected): \SimpleXMLElement
    {
        $xml = @simplexml_load_string($body, \SimpleXMLElement::class, LIBXML_NONET);
        if ($xml === false || $xml->getName() !== $expected) {
            throw new \RuntimeException('S3 yanıtı doğrulanamadı.');
        }

        return $xml;
    }

    private function sign(BackupPlan $plan, string $method, string $key, string $hash, array $headers = [], array $query = []): array
    {
        return S3SignatureV4::sign($method, (string)$plan->s3Endpoint(), (string)$plan->s3Bucket(), $key,
            (string)$plan->s3Region(), (string)$plan->s3AccessKey(), Crypto::decrypt((string)$plan->s3SecretKey()),
            $hash, $headers, $query);
    }

    private function request(array $signed, array $options = []): string
    {
        $headers = [];
        foreach ($signed['headers'] as $name => $value) {
            if (preg_match('/[\r\n\x00]/', $value)) {
                throw new \InvalidArgumentException('Geçersiz S3 başlığı.');
            }
            $headers[] = $name.': '.$value;
        }

        $curl = curl_init($signed['url']);
        curl_setopt_array($curl, $options + [
            CURLOPT_HTTPHEADER => $headers, CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 60,
        ]);
        $body = curl_exec($curl);
        $code = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        if ($body === false || $code < 200 || $code >= 300) {
            throw new \RuntimeException('S3 isteği başarısız oldu (HTTP '.$code.').');
        }

        return $body;
    }

    private function objectPrefix(BackupPlan $plan): string
    {
        $prefix = trim((string)$plan->s3PathPrefix(), '/');

        return $prefix !== '' ? $prefix.'/' : '';
    }
}
