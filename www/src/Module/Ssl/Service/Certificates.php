<?php

declare(strict_types=1);

namespace App\Module\Ssl\Service;

use App\Module\Site\Entity\Domain;
use App\Module\Ssl\Entity\Certificate;
use App\Module\WebServer\Nginx\Renderer;
use App\Module\WebServer\Nginx\Vhosts;
use App\Shared\System\Command;
use App\Shared\System\CommandExecutor;
use App\Shared\System\Command\WriteFileCommand;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

class Certificates
{
    public function __construct(
        private readonly Acme $acme,
        private readonly CommandExecutor $executor,
        private readonly LoggerInterface $logger,
        private readonly EntityManagerInterface $entityManager,
        private readonly Vhosts $vhosts,
    ) {
    }

    public function issue(Domain $domain, array $names, bool $trial = false): Certificate
    {
        $names = $this->names($domain, $names);
        [$chain, $key] = $this->acme->issue($domain, $names, $trial);
        $certificate = $this->certificate($domain, $names, $chain, $key, Certificate::TYPE_LETS_ENCRYPT);
        if (!$trial) {
            $this->activate($domain, $certificate, $chain, $key);
        }

        return $certificate;
    }

    public function install(Domain $domain, string $chain, #[\SensitiveParameter] string $key, array $names): Certificate
    {
        $names = $this->names($domain, $names);
        $certificate = $this->certificate($domain, $names, $chain, $key, Certificate::TYPE_CUSTOM);
        $this->activate($domain, $certificate, $chain, $key);

        return $certificate;
    }

    private function certificate(Domain $domain, array $names, string $chain, #[\SensitiveParameter] string $key, string $type): Certificate
    {
        $expiration = $this->validate($chain, $key, $names);
        $certificate = new Certificate();
        $certificate->setType($type);
        $certificate->setName($names[0]);
        $certificate->setDomains($names);
        $certificate->setAutoRenew($type === Certificate::TYPE_LETS_ENCRYPT);
        $certificate->setValidUntil($expiration);
        $certificate->setDomain($domain);

        return $certificate;
    }

    private function names(Domain $domain, array $names): array
    {
        $name = strtolower($domain->getDomainName());
        $allowed = [$name, 'www.'.$name];
        foreach ($domain->subdomains() as $subdomain) {
            $host = strtolower($subdomain->host());
            $allowed[] = str_ends_with($host, '.'.$name) ? $host : $host.'.'.$name;
        }
        $names = array_unique(array_map(static fn (string $host): string => strtolower(trim($host)), $names));
        if (!in_array($name, $names, true) || array_diff($names, $allowed)) {
            throw new \InvalidArgumentException('Invalid certificate domains.');
        }
        foreach ($names as $host) {
            if (!filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) {
                throw new \InvalidArgumentException('Invalid certificate hostname.');
            }
        }
        $assigned = $this->entityManager->getRepository(Domain::class)->findBy(['domainName' => $names]);

        if (count($assigned) !== 1 || $assigned[0] !== $domain) {
            throw new \InvalidArgumentException('Certificate domains belong to another site.');
        }

        return [$name, ...array_diff($names, [$name])];
    }

    private function validate(string $pem, #[\SensitiveParameter] string $key, array $names): \DateTime
    {
        if (!preg_match('/\A\s*-----BEGIN (?:RSA |EC )?PRIVATE KEY-----/', $key)) {
            throw new \InvalidArgumentException('Invalid private key format.');
        }

        $pattern = '/-----BEGIN CERTIFICATE-----[A-Za-z0-9+\/=\s]+-----END CERTIFICATE-----/';
        if (trim((string) preg_replace($pattern, '', $pem)) !== '' || !preg_match_all($pattern, $pem, $blocks)) {
            throw new \InvalidArgumentException('Invalid certificate chain format.');
        }
        $certificate = null;
        foreach ($blocks[0] as $block) {
            $parsed = @openssl_x509_read($block);
            if (!$parsed) {
                throw new \InvalidArgumentException('Invalid certificate in chain.');
            }
            $certificate ??= $parsed;
        }

        if (!$certificate || !@openssl_x509_check_private_key($certificate, $key)) {
            throw new \InvalidArgumentException('Private key does not match certificate.');
        }
        $data = openssl_x509_parse($certificate);
        if (!$data || $data['validFrom_time_t'] > time() || $data['validTo_time_t'] <= time()) {
            throw new \InvalidArgumentException('Certificate is outside its validity period.');
        }
        preg_match_all('/(?:^|,\\s*)DNS:([^,]+)/i', $data['extensions']['subjectAltName'] ?? '', $matches);
        $dns = array_map('strtolower', isset($data['extensions']['subjectAltName']) ? $matches[1] : (array) ($data['subject']['CN'] ?? ''));
        foreach ($names as $host) {
            if (!in_array($host, $dns, true) && !in_array(preg_replace('/^[^.]+\\./', '*.', $host), $dns, true)) {
                throw new \InvalidArgumentException('Certificate does not cover all requested domains.');
            }
        }

        return new \DateTime('@'.$data['validTo_time_t']);
    }

    public function renew(Certificate $certificate): Certificate
    {
        $domain = $certificate->domain();
        if ($domain?->activeCertificate() !== $certificate || !$certificate->autoRenew()
            || $certificate->type() !== Certificate::TYPE_LETS_ENCRYPT) {
            throw new \InvalidArgumentException('Certificate is not eligible for automatic renewal.');
        }

        return $this->issue($domain, array_intersect($certificate->domains(), SiteDns::names($domain)), false);
    }

    public function delete(Domain $site, Certificate $certificate): void
    {
        if ($certificate->domain() !== $site) {
            throw new \InvalidArgumentException('Certificate belongs to another site.');
        }
        $remove = function () use ($certificate): void {
            $this->entityManager->remove($certificate);
            $this->entityManager->flush();
        };
        if ($site->activeCertificate() === $certificate) {
            $site->setActiveCertificate(null);
            try {
                $this->vhosts->update($site, null, $remove);
            } catch (\Throwable $error) {
                $site->setActiveCertificate($certificate);

                throw $error;
            }
        } else {
            $remove();
        }
        $site->removeCertificate($certificate);
    }

    private function activate(Domain $domain, Certificate $certificate, string $chain, #[\SensitiveParameter] string $privateKey): void
    {
        $name = $domain->getDomainName();
        $previous = $domain->activeCertificate();
        $base = Renderer::SSL_CERTIFICATE_PATH.$name;
        $suffix = '.'.bin2hex(random_bytes(8));
        $files = ['.crt' => $chain, '.key' => $privateKey];
        $changes = [];
        $swapped = [];
        try {
            foreach ($files as $extension => $contents) {
                $file = $base.$extension;
                $stage = $file.$suffix;
                $changes[$file] = $stage;
                $write = new WriteFileCommand();
                $write->setFile($stage);
                $write->setCommand('/usr/bin/sudo -n /usr/bin/php -r '.escapeshellarg(
                    'umask(0077); $fp = fopen($argv[1], "xb"); if (!$fp || stream_copy_to_stream(STDIN, $fp) === false || !fclose($fp)) exit(1);'
                ).' -- '.escapeshellarg($stage));
                $write->setContent($contents);
                $this->executor->execute($write, 10);
                $this->fileCommand('/bin/chmod 600 '.escapeshellarg($stage));
            }
            foreach ($changes as $file => $stage) {
                if ($previous) {
                    $this->fileCommand('/bin/cp -p '.escapeshellarg($file).' '.escapeshellarg($stage.'.bak'));
                }
                $this->fileCommand('/bin/mv -f '.escapeshellarg($stage).' '.escapeshellarg($file));
                $swapped[$file] = $stage;
            }
            $domain->setActiveCertificate($certificate);
            $this->vhosts->update($domain, null, function () use ($certificate): void {
                $this->entityManager->persist($certificate);
                $this->entityManager->flush();
            });
        } catch (\Throwable $error) {
            $domain->setActiveCertificate($previous);
            $restored = true;
            foreach ($swapped as $file => $stage) {
                try {
                    $this->fileCommand($previous
                        ? '/bin/mv -f '.escapeshellarg($stage.'.bak').' '.escapeshellarg($file)
                        : '/bin/rm -f '.escapeshellarg($file));
                } catch (\Throwable) {
                    $restored = false;
                    $this->logger->error('Sertifika dosyası geri yüklenemedi: '.$file);
                }
            }
            foreach ($changes as $file => $stage) {
                $this->cleanup($stage);
                if ($previous && !isset($swapped[$file])) {
                    $this->cleanup($stage.'.bak');
                }
            }
            if ($previous && $swapped && $restored) {
                try {
                    $this->fileCommand('/usr/sbin/nginx -s reload');
                } catch (\Throwable) {
                    $this->logger->error('Önceki sertifika geri yüklendi ancak Nginx yenilenemedi.');
                }
            }

            throw $error;
        }

        $domain->addCertificate($certificate);
        if ($previous) {
            foreach ($changes as $stage) {
                $this->cleanup($stage.'.bak');
            }
        }
    }

    private function cleanup(string $path): void
    {
        try {
            $this->fileCommand('/bin/rm -f '.escapeshellarg($path));
        } catch (\Throwable) {
            $this->logger->error('Sertifika geçici kopyası temizlenemedi.');
        }
    }

    private function fileCommand(string $operation): void
    {
        $command = new Command();
        $command->setName('CertificateFiles');
        $command->setCommand('/usr/bin/sudo -n '.$operation);
        $this->executor->execute($command, 15);
    }
}
