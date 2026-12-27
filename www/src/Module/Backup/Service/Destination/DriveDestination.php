<?php

declare(strict_types=1);

namespace App\Module\Backup\Service\Destination;

use App\Module\Backup\Entity\BackupPlan;
use App\Module\Backup\Service\Archiver;
use App\Module\Panel\Service\ExternalConnections;
use App\Module\Site\Entity\Domain;
use Symfony\Component\Process\Process;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class DriveDestination
{
    public function __construct(private ExternalConnections $connections, private HttpClientInterface $http)
    {
    }

    public function upload(BackupPlan $plan, Domain $domain, string $file): void
    {
        if ($file !== Archiver::BACKUP_DIRECTORY.'/'.basename($file)
            || !preg_match('/^[a-zA-Z0-9_.-]+\.tar\.gz$/D', basename($file))) {
            throw new \InvalidArgumentException('Geçersiz arşiv.');
        }
        $meta = new Process(['/usr/bin/sudo', '-n', '/usr/bin/php', '-r',
            'if (is_link($argv[1]) || !is_file($argv[1])) exit(1); echo filesize($argv[1]);', '--', $file]);
        $size = (int) $meta->mustRun()->getOutput();
        if ($size < 1) {
            throw new \RuntimeException('Arşiv okunamadı.');
        }
        $process = proc_open(['/usr/bin/sudo', '-n', '/bin/cat', '--', $file], [
            0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w'],
        ], $pipes);
        if (!is_resource($process)) {
            throw new \RuntimeException('Arşiv okunamadı.');
        }
        try {
            $this->send($pipes[1], $size, basename($file), $plan, $domain);
        } finally {
            fclose($pipes[1]);
            $status = proc_close($process);
        }
        if ($status !== 0) {
            throw new \RuntimeException('Arşiv akışı kesildi.');
        }
    }

    public function send($stream, int $size, string $name, BackupPlan $plan, Domain $domain): void
    {
        [$folder, $token] = $this->connections->drive();
        $options = ['auth_bearer' => $token, 'max_redirects' => 0, 'timeout' => 60];
        $scope = implode(':', [$plan->uuid(), $domain->account()?->uuid() ?? 'root', $domain->uuid()]);
        $session = $this->http->request('POST', 'https://www.googleapis.com/upload/drive/v3/files', $options + [
            'query' => ['uploadType' => 'resumable', 'supportsAllDrives' => 'true', 'fields' => 'id,size,md5Checksum'],
            'headers' => ['X-Upload-Content-Length' => $size, 'X-Upload-Content-Type' => 'application/gzip'],
            'json' => ['name' => $name, 'parents' => [$folder], 'appProperties' => ['panelixBackup' => $scope]],
        ]);
        $url = $session->getHeaders()['location'][0] ?? '';
        if (!str_starts_with($url, 'https://www.googleapis.com/upload/drive/')) {
            throw new \RuntimeException('Geçersiz Drive yükleme adresi.');
        }
        $hash = hash_init('md5');
        for ($offset = 0; $offset < $size; $offset += $length) {
            $length = min(8388608, $size - $offset);
            $chunk = stream_get_contents($stream, $length);
            if (strlen((string) $chunk) !== $length) {
                throw new \RuntimeException('Eksik arşiv.');
            }
            hash_update($hash, $chunk);
            $end = $offset + $length - 1;
            $response = $this->http->request('PUT', $url, $options + ['body' => $chunk, 'headers' => [
                'Content-Type' => 'application/gzip', 'Content-Range' => "bytes $offset-$end/$size",
            ]]);
            if ($end < $size - 1 && ($response->getStatusCode() !== 308
                || ($response->getHeaders(false)['range'][0] ?? '') !== 'bytes=0-'.$end)) {
                throw new \RuntimeException('Eksik Drive aktarımı.');
            }
        }
        $data = $response->toArray();
        if (empty($data['id']) || (int) ($data['size'] ?? 0) !== $size || ($data['md5Checksum'] ?? '') !== hash_final($hash)) {
            throw new \RuntimeException('Yüklenen arşiv doğrulanamadı.');
        }
        if ($plan->keepRemote() <= 0) {
            return;
        }
        $files = [];
        $page = null;
        do {
            $result = $this->http->request('GET', 'https://www.googleapis.com/drive/v3/files', $options + [
                'query' => ['q' => "'$folder' in parents and trashed = false and appProperties has { key='panelixBackup' and value='$scope' }",
                    'supportsAllDrives' => 'true', 'includeItemsFromAllDrives' => 'true',
                    'pageToken' => $page, 'orderBy' => 'createdTime desc', 'fields' => 'nextPageToken,files(id)'],
            ])->toArray();
            $files = array_merge($files, array_column($result['files'] ?? [], 'id'));
            $page = $result['nextPageToken'] ?? null;
        } while ($page);
        if (!in_array($data['id'], $files, true)) {
            return;
        }
        foreach (array_slice($files, $plan->keepRemote()) as $id) {
            if ($id !== $data['id']) {
                $this->http->request('PATCH', 'https://www.googleapis.com/drive/v3/files/'.rawurlencode($id),
                    $options + ['query' => ['supportsAllDrives' => 'true'], 'json' => ['trashed' => true]])->getContent();
            }
        }
    }
}
