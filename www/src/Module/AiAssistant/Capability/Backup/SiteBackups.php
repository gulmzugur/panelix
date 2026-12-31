<?php

declare(strict_types=1);

namespace App\Module\AiAssistant\Capability\Backup;

use App\Module\Backup\Service\ArchiveName;
use App\Module\Backup\Service\Archiver;
use App\Module\Site\Entity\Domain;

final class SiteBackups
{
    public function __construct(private readonly Archiver $archiver)
    {
    }

    private function archives(Domain $site): array
    {
        $archives = array_filter($this->archiver->list(), static fn ($row) => ArchiveName::belongs($site, $row['file']));
        usort($archives, static fn ($a, $b) => strcmp($b['file'], $a['file']));

        return $archives;
    }

    public function latest(Domain $site): ?string
    {
        return $this->archives($site)[0]['file'] ?? null;
    }

    public function verifyLatest(Domain $site, string $archive): void
    {
        if (!ArchiveName::belongs($site, $archive) || $this->latest($site) !== $archive) {
            throw new \DomainException('Yedek listesi değişti. Yeni önizleme oluşturun.');
        }
        $this->archiver->verify($archive);
    }

    public function createVerified(Domain $site): string
    {
        $archive = basename($this->archiver->create($site));
        $this->archiver->verify($archive);

        return $archive;
    }

    public function report(Domain $site): string
    {
        try {
            $archives = $this->archives($site);
        } catch (\Throwable) {
            return 'Yedek deposu okunamadı. Depo bağlantısını ve izinleri kontrol edin.';
        }
        if (!$archives) {
            return 'Bu siteyle eşleşen yerel arşiv bulunamadı. Değişiklikten önce site yedeği oluşturun.';
        }
        $last = $archives[0];
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d H-i-s', ArchiveName::timestamp($last['file']));
        $age = $date ? time() - $date->getTimestamp() : -1;
        $lines = ['Yerel arşiv sayısı · '.count($archives), match (true) {
            !$last['size'] => 'Son arşiv boş. Yeni yedek oluşturun.',
            $age < 0 => 'Son arşivin tarihi doğrulanamadı. Sunucu saatini kontrol edin.',
            $age > 86400 => 'Son yedek 24 saatten eski. Değişiklik öncesi yeni yedek önerilir.',
            default => 'Son 24 saat içinde arşiv var.',
        }];
        foreach (array_slice($archives, 0, 3) as $row) {
            $lines[] = ArchiveName::timestamp($row['file']).' · '.round($row['size'] / 1048576, 2).' MiB';
        }
        $lines[] = 'Listeleme bütünlüğü doğrulamaz. Son arşivi doğrulamak için “/verify '.$site->getDomainName().'” yazın.';

        return implode("\n", $lines);
    }
}
