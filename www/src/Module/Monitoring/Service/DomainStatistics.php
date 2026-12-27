<?php

declare(strict_types=1);

namespace App\Module\Monitoring\Service;

use App\Module\Account\Entity\Account;
use App\Module\Monitoring\Entity\DomainBandwidth;
use App\Module\Site\Entity\Domain;
use App\Shared\System\Command;
use App\Shared\System\CommandExecutor;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Site bazlı kaynak istatistikleri: disk kullanımı, bant genişliği, process sayısı.
 */
class DomainStatistics
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly CommandExecutor $commandExecutor,
    ) {
    }

    /**
     * Domain disk kullanımı (du) — bytes.
     */
    public function diskUsage(Domain $domain): int
    {
        $command = new Command();
        $command->setName('DomainDiskUsage');
        $command->setCommand(sprintf(
            '/usr/bin/sudo /bin/du -sb %s 2>/dev/null | /usr/bin/awk \'{print $1}\'',
            escapeshellarg($domain->userHome())
        ));

        try {
            $this->commandExecutor->execute($command, 30);

            return (int)trim($command->output() ?? '0');
        } catch (\Exception $e) {
            return 0;
        }
    }

    /**
     * Kullanıcının process sayısı.
     */
    public function processCount(Domain $domain): int
    {
        $command = new Command();
        $command->setName('UserProcessCount');
        $command->setCommand(sprintf(
            '/usr/bin/pgrep -u %s | /usr/bin/wc -l',
            escapeshellarg($domain->user())
        ));

        try {
            $this->commandExecutor->execute($command, 10);

            return (int)trim($command->output() ?? '0');
        } catch (\Exception $e) {
            return 0;
        }
    }

    /**
     * En çok kaynak tüketen process'ler (top process monitoring).
     */
    public function topProcesses(int $limit = 10): array
    {
        $command = new Command();
        $command->setName('TopProcesses');
        $command->setCommand(sprintf(
            '/usr/bin/ps -eo user,pid,pcpu,pmem,rss,etime,comm --sort=-%%cpu | /usr/bin/head -n %d',
            max(1, min(100, $limit)) + 1
        ));

        try {
            $this->commandExecutor->execute($command, 15);
        } catch (\Exception $e) {
            return [];
        }

        $processes = [];
        $lines = preg_split('/\r?\n/', trim($command->output() ?? ''));
        array_shift($lines); // header

        foreach ($lines as $line) {
            $parts = preg_split('/\s+/', trim($line), 7);

            if (count($parts) < 7) {
                continue;
            }

            $processes[] = [
                'user' => $parts[0],
                'pid' => $parts[1],
                'cpu' => $parts[2],
                'mem' => $parts[3],
                'rss' => (int)$parts[4] * 1024,
                'elapsed' => $parts[5],
                'command' => $parts[6],
            ];
        }

        return $processes;
    }

    public function monthly(Account $account): int
    {
        $start = new \DateTimeImmutable('first day of this month midnight');

        return (int) $this->entityManager->createQueryBuilder()
            ->select('COALESCE(SUM(b.txBytes + b.rxBytes), 0)')
            ->from(DomainBandwidth::class, 'b')
            ->join('b.domain', 'd')
            ->where('d.account = :account')
            ->andWhere('b.day >= :start AND b.day < :end')
            ->setParameter('account', $account)
            ->setParameter('start', $start, Types::DATE_IMMUTABLE)
            ->setParameter('end', $start->modify('+1 month'), Types::DATE_IMMUTABLE)
            ->getQuery()->getSingleScalarResult();
    }

    public function bandwidthLimitExceeded(Domain $domain): bool
    {
        $account = $domain->account();
        $limit = $account?->bandwidthLimitBytes();

        return $limit > 0 && $this->monthly($account) > $limit;
    }
}
