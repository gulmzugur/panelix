<?php

declare(strict_types=1);

namespace App\Module\Monitoring\Service;

use App\Module\Panel\Entity\Config;
use App\Shared\System\Command;
use App\Shared\System\CommandExecutor;
use Doctrine\ORM\EntityManagerInterface;

/**
 * İnternet hız testi.
 *
 * Sunucunun ağ bağlantısı üzerinden ölçülebilen indirme/yükleme hızını ölçer
 * (Cloudflare speed endpoint, anahtar gerektirmez) ve sonucu config tablosunda
 * saklar (speedtest_* anahtarları).
 */
class SpeedTest
{
    public const CONFIG_KEY_DOWNLOAD = 'speedtest_download_bps';
    public const CONFIG_KEY_UPLOAD = 'speedtest_upload_bps';
    public const CONFIG_KEY_MEASURED_AT = 'speedtest_measured_at';

    private const DOWNLOAD_URL = 'https://speed.cloudflare.com/__down?bytes=25000000';
    private const UPLOAD_BYTES = 1000000;

    public function __construct(
        private readonly CommandExecutor $commandExecutor = new CommandExecutor(),
        private readonly ?EntityManagerInterface $entityManager = null,
    ) {
    }

    /**
     * Hız testini çalıştırır ve sonucu döner (bps).
     */
    public function run(): array
    {
        $downloadBps = $this->measureDownload();
        $uploadBps = $this->measureUpload();

        $measuredAt = (new \DateTimeImmutable())->format(\DateTimeInterface::ATOM);
        if ($this->entityManager !== null) {
            $this->store(self::CONFIG_KEY_DOWNLOAD, (string)$downloadBps);
            $this->store(self::CONFIG_KEY_UPLOAD, (string)$uploadBps);
            $this->store(self::CONFIG_KEY_MEASURED_AT, $measuredAt);
            $this->entityManager->flush();
        }

        return [
            'downloadBps' => $downloadBps,
            'uploadBps' => $uploadBps,
            'downloadMbps' => round($downloadBps / 1000000, 2),
            'uploadMbps' => round($uploadBps / 1000000, 2),
            'measuredAt' => $measuredAt,
        ];
    }

    /**
     * Son kaydedilen test sonucu.
     */
    public function latest(): ?array
    {
        if ($this->entityManager === null) {
            return null;
        }

        $repository = $this->entityManager->getRepository(Config::class);

        $download = $repository->findOneBy(['configKey' => self::CONFIG_KEY_DOWNLOAD]);
        $upload = $repository->findOneBy(['configKey' => self::CONFIG_KEY_UPLOAD]);
        $measuredAt = $repository->findOneBy(['configKey' => self::CONFIG_KEY_MEASURED_AT]);

        if ($download === null) {
            return null;
        }

        return [
            'downloadBps' => (int)$download->configValue(),
            'uploadBps' => $upload !== null ? (int)$upload->configValue() : null,
            'downloadMbps' => round(((int)$download->configValue()) / 1000000, 2),
            'uploadMbps' => $upload !== null ? round(((int)$upload->configValue()) / 1000000, 2) : null,
            'measuredAt' => $measuredAt !== null ? $measuredAt->configValue() : null,
        ];
    }

    private function measureDownload(): int
    {
        return $this->measure('SpeedTestDownload', sprintf(
            '/usr/bin/curl -q -fsS --max-time 20 -o /dev/null -w %%{speed_download} %s',
            escapeshellarg(self::DOWNLOAD_URL),
        ));
    }

    private function measureUpload(): int
    {
        return $this->measure('SpeedTestUpload', sprintf(
            '/usr/bin/head -c %d /dev/zero | /usr/bin/curl -q -fsS --max-time 20 -o /dev/null -w %%{speed_upload} --data-binary @- %s',
            self::UPLOAD_BYTES,
            escapeshellarg('https://speed.cloudflare.com/__up'),
        ));
    }

    private function measure(string $name, string $line): int
    {
        $command = new Command();
        $command->setName($name);
        $command->setCommand($line);

        try {
            $this->commandExecutor->execute($command, 25);
        } catch (\Exception $exception) {
            throw new \RuntimeException('Speed measurement failed.', 0, $exception);
        }
        if (!is_numeric($command->output()) || (float) $command->output() <= 0) {
            throw new \RuntimeException('Invalid speed measurement.');
        }

        // curl saniyede bayt döndürür. API saniyede bit kullanır.
        return (int) round(8 * (float) $command->output());
    }

    private function store(string $name, string $value): void
    {
        $repository = $this->entityManager->getRepository(Config::class);
        $config = $repository->findOneBy(['configKey' => $name]);

        if ($config === null) {
            $config = new Config();
            $config->setConfigKey($name);
            $this->entityManager->persist($config);
        }

        $config->setConfigValue($value);
    }
}