<?php

declare(strict_types=1);

namespace App\Module\Account\Service;

use App\Module\Account\Entity\Account;
use App\Module\Database\Entity\Database;
use App\Module\Mail\Entity\Mailbox;
use App\Module\Monitoring\Entity\DomainBandwidth;
use App\Module\Monitoring\Service\DomainStatistics;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

final class Usage
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly DomainStatistics $domainStatistics,
    ) {
    }

    /** @param list<Account> $accounts */
    public function summary(array $accounts, CacheInterface $cache): array
    {
        $names = [];
        foreach ($accounts as $account) {
            foreach ($account->domains() as $site) {
                $names[$site->id()] = $site->getDomainName();
            }
        }

        $mail = $names ? $this->mailboxes(array_values($names)) : [];
        $databases = $names ? $this->databases(array_keys($names)) : [];
        $traffic = $names ? $this->traffic(array_keys($names)) : [];
        $result = [];
        foreach ($accounts as $account) {
            $disk = $boxes = $count = $bytes = 0;
            foreach ($account->domains() as $site) {
                $boxes += (int) ($mail[$site->getDomainName()] ?? 0);
                $count += (int) ($databases[$site->id()] ?? 0);
                $bytes += (int) ($traffic[$site->id()] ?? 0);
                $disk += $cache->get('panel.disk.'.$site->uuid(), function (ItemInterface $item) use ($site): int {
                    $item->expiresAfter(300);

                    return $this->domainStatistics->diskUsage($site);
                });
            }
            $result[$account->uuid()] = [
                'disk' => $disk,
                'mail' => $boxes,
                'databases' => $count,
                'traffic' => $bytes,
            ];
        }

        return $result;
    }

    public function daily(Account $owner): array
    {
        $today = new \DateTimeImmutable('today');
        $rows = $this->entityManager->createQueryBuilder()
            ->select('b.day AS day, SUM(b.rxBytes) AS rx, SUM(b.txBytes) AS tx')
            ->from(DomainBandwidth::class, 'b')
            ->join('b.domain', 'd')
            ->where('d.account = :account')
            ->setParameter('account', $owner)
            ->andWhere('b.day >= :start AND b.day <= :today')
            ->setParameter('start', $today->modify('-29 days'), Types::DATE_IMMUTABLE)
            ->setParameter('today', $today, Types::DATE_IMMUTABLE)
            ->groupBy('b.day')
            ->orderBy('b.day', 'ASC')
            ->getQuery()
            ->getArrayResult();

        return array_map(static fn (array $row): array => [
            'day' => $row['day']->format('Y-m-d'),
            'rx' => (int) $row['rx'],
            'tx' => (int) $row['tx'],
        ], $rows);
    }

    public function limits(Account $owner): array
    {
        $sites = [];
        foreach ($owner->domains() as $domain) {
            $sites[] = $domain->id();
        }
        $traffic = $sites ? $this->traffic($sites) : [];
        $rows = [];
        $diskTotal = 0;
        $diskMeasured = false;
        $bandwidthTotal = 0;

        foreach ($owner->domains() as $domain) {
            $bandwidth = (int) ($traffic[$domain->id()] ?? 0);

            try {
                $disk = $this->domainStatistics->diskUsage($domain);
                $diskMeasured = true;
            } catch (\Exception) {
                $disk = null;
            }

            if ($disk !== null) {
                $diskTotal += $disk;
            }

            $bandwidthTotal += $bandwidth;

            $rows[] = [
                'domain' => $domain,
                'disk' => $disk,
                'bandwidth' => $bandwidth,
            ];
        }

        return compact('rows', 'diskTotal', 'diskMeasured', 'bandwidthTotal');
    }

    private function mailboxes(array $names): array
    {
        $rows = $this->entityManager->createQueryBuilder()
            ->select('m.domain AS name, COUNT(b.id) AS total')
            ->from(Mailbox::class, 'b')
            ->join('b.mailDomain', 'm')
            ->where('m.domain IN (:names)')
            ->setParameter('names', $names)
            ->groupBy('m.domain')
            ->getQuery()->getArrayResult();

        return array_column($rows, 'total', 'name');
    }

    private function databases(array $sites): array
    {
        $rows = $this->entityManager->createQueryBuilder()
            ->select('IDENTITY(d.domain) AS site, COUNT(d.id) AS total')
            ->from(Database::class, 'd')
            ->where('d.domain IN (:sites)')
            ->setParameter('sites', $sites)
            ->groupBy('d.domain')
            ->getQuery()->getArrayResult();

        return array_column($rows, 'total', 'site');
    }

    private function traffic(array $sites): array
    {
        $start = new \DateTimeImmutable('first day of this month midnight');
        $rows = $this->entityManager->createQueryBuilder()
            ->select('IDENTITY(b.domain) AS site, SUM(b.rxBytes) + SUM(b.txBytes) AS total')
            ->from(DomainBandwidth::class, 'b')
            ->where('b.domain IN (:sites)')
            ->andWhere('b.day >= :start AND b.day < :end')
            ->setParameter('sites', $sites)
            ->setParameter('start', $start, Types::DATE_IMMUTABLE)
            ->setParameter('end', $start->modify('+1 month'), Types::DATE_IMMUTABLE)
            ->groupBy('b.domain')
            ->getQuery()->getArrayResult();

        return array_column($rows, 'total', 'site');
    }
}
