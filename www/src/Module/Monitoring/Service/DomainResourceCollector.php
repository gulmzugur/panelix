<?php

declare(strict_types=1);

namespace App\Module\Monitoring\Service;

use App\Module\Monitoring\Entity\DomainResourceUsage;
use App\Module\Site\Entity\Domain;
use App\Shared\System\Command;
use App\Shared\System\CommandExecutor;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Measure site UIDs, including workers started outside systemd user slices.
 * Fall back to cgroup counters when procfs is unavailable.
 */
class DomainResourceCollector
{
    private const CGROUP_BASE = '/sys/fs/cgroup/user.slice';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly CommandExecutor $commandExecutor = new CommandExecutor(),
        private readonly bool $useProcfs = true,
    ) {
    }

    /**
     * Tüm domain'ler için örnek alır ve domain_resource_usage'a yazar.
     */
    public function collectAll(): void
    {
        $userMap = $this->resolveUsers();

        if ($userMap === []) {
            return;
        }

        $start = hrtime(true);
        $sample1 = $this->readSample(array_keys($userMap));

        usleep(200000); // 200ms

        $sample2 = $this->readSample(array_keys($userMap));

        $elapsed = max(1, (hrtime(true) - $start) / 1000);
        $time = new \DateTimeImmutable();
        foreach ($userMap as $uid => $domains) {
            if (!isset($sample2[$uid]) || !array_filter($sample2[$uid], static fn ($value) => null !== $value)) {
                continue;
            }

            foreach ($domains as $domain) {
                $usage = new DomainResourceUsage();
                $usage->setDomain($domain);
                $usage->setCreatedAt($time);

                $cpu1 = $sample1[$uid]['cpuUsageUsec'] ?? null;
                $cpu2 = $sample2[$uid]['cpuUsageUsec'] ?? null;

                foreach ($sample2[$uid]['workers'] ?? [] as $key => $counter) {
                    $cpu2 += max(0, $counter - ($sample1[$uid]['workers'][$key] ?? $counter));
                }

                if ($cpu1 !== null && $cpu2 !== null && $cpu2 >= $cpu1) {
                    // delta_usec / elapsed_usec * 100
                    $usage->setCpuPercent((int)round((($cpu2 - $cpu1) / $elapsed) * 100));
                }

                $memory = $sample2[$uid]['memoryBytes'] ?? null;

                if ($memory !== null) {
                    $usage->setMemoryBytes($memory);
                }

                $pids = $sample2[$uid]['processCount'] ?? null;

                if ($pids !== null) {
                    $usage->setProcessCount($pids);
                }

                $this->entityManager->persist($usage);
            }
        }

        $this->entityManager->flush();
    }

    /**
     * Her domain için en güncel örnek (API + panel gösterimi).
     */
    public function latestPerDomain(): array
    {
        $rows = $this->entityManager->getConnection()->fetchAllAssociative(<<<'SQL'
            SELECT d.uuid, d.domain_name, a.uuid AS account_uuid, a.name AS account,
                   u.cpu_percent, u.memory_bytes, u.process_count, u.created_at
            FROM domain d
            JOIN account a ON a.id = d.account_id
            LEFT JOIN domain_resource_usage u ON u.id = (
                SELECT m.id FROM domain_resource_usage m
                WHERE m.domain_id = d.id
                ORDER BY m.created_at DESC, m.id DESC LIMIT 1
            )
            ORDER BY d.domain_name
            SQL);

        return array_map(static fn (array $row): array => [
            'uuid' => $row['uuid'],
            'domainName' => $row['domain_name'],
            'accountUuid' => $row['account_uuid'],
            'account' => $row['account'],
            'cpuPercent' => (int) $row['cpu_percent'],
            'memoryBytes' => (int) $row['memory_bytes'],
            'processCount' => (int) $row['process_count'],
            'sampledAt' => null === $row['created_at'] ? null : (new \DateTimeImmutable($row['created_at']))->format(\DateTimeInterface::ATOM),
        ], $rows);
    }

    /**
     * Site user → uid çözümü (id -u, sudoers'da /usr/bin/id var).
     * [uid => [Domain, ...]]
     */
    private function resolveUsers(): array
    {
        $domains = $this->entityManager->getRepository(Domain::class)->findAll();
        $userMap = [];
        $uidCache = [];

        foreach ($domains as $domain) {
            $user = $domain->user();

            if (null === $user || !preg_match('/^[a-z_][a-z0-9_.-]*$/iD', $user)) {
                continue;
            }

            if (!array_key_exists($user, $uidCache)) {
                $uidCache[$user] = $this->resolveUid($user);
            }

            $uid = $uidCache[$user];

            if ($uid === null) {
                continue;
            }

            $userMap[$uid][] = $domain;
        }

        return $userMap;
    }

    private function resolveUid(string $user): ?int
    {
        $command = new Command();
        $command->setName('UserId');
        $command->setCommand(sprintf('/usr/bin/sudo /usr/bin/id -u %s', escapeshellarg($user)));

        try {
            $this->commandExecutor->execute($command, 10);
        } catch (\Exception $e) {
            return null;
        }

        $uid = (int)trim($command->output() ?? '');

        return $uid > 0 ? $uid : null;
    }

    private function processSample(array $uids): ?array
    {
        if (!$this->useProcfs || PHP_OS_FAMILY !== 'Linux' || !is_readable('/proc/1/status') || !function_exists('shell_exec')) {
            return null;
        }
        static $ticks;
        $ticks ??= (int) shell_exec('/usr/bin/getconf CLK_TCK');
        if ($ticks < 1 || !($paths = glob('/proc/[0-9]*/status'))) {
            return null;
        }

        $rows = array_fill_keys($uids, ['cpuUsageUsec' => 0, 'memoryBytes' => 0, 'processCount' => 0]);
        foreach ($paths as $path) {
            // Processes can terminate between directory enumeration and either read.
            $status = @file_get_contents($path);
            if (!$status || !preg_match('/^Uid:\s+\d+\s+(\d+)/m', $status, $id) || !isset($rows[$id[1]])) {
                continue;
            }
            $stat = @file_get_contents(dirname($path).'/stat');
            if (!$stat || false === ($end = strrpos($stat, ')'))) {
                continue;
            }
            $fields = explode(' ', substr($stat, $end + 2));
            if (!isset($fields[19])) {
                continue;
            }
            $uid = (int) $id[1];
            $rows[$uid]['processCount']++;
            if (preg_match('/^VmRSS:\s+(\d+)/m', $status, $rss)) {
                $rows[$uid]['memoryBytes'] += 1024 * (int) $rss[1];
            }
            $key = dirname($path).':'.$fields[19];
            $rows[$uid]['workers'][$key] = (int) round(((int) $fields[11] + (int) $fields[12]) * 1000000 / $ticks);
        }

        return $rows;
    }

    private function readSample(array $uids): array
    {
        if (null !== ($rows = $this->processSample($uids))) {
            return $rows;
        }
        $files = [];

        foreach ($uids as $uid) {
            $files[] = sprintf('%s/user-%d.slice/cpu.stat', self::CGROUP_BASE, $uid);
            $files[] = sprintf('%s/user-%d.slice/memory.current', self::CGROUP_BASE, $uid);
            $files[] = sprintf('%s/user-%d.slice/pids.current', self::CGROUP_BASE, $uid);
        }

        $command = new Command();
        $command->setName('CgroupSample');
        $command->setCommand(sprintf('/usr/bin/sudo /usr/bin/tail -n +1 %s', implode(' ', array_map('escapeshellarg', $files))));

        try {
            $this->commandExecutor->execute($command, 30);
        } catch (\Exception $e) {
            // tail eksik dosyalarda 1 döner ama okuyabildiklerini basar —
            // setOutput throw öncesi çağrıldığı için çıktı Command'ta durur.
        }

        return $this->parseSampleOutput((string)$command->output());
    }

    private function parseSampleOutput(string $output): array
    {
        $result = [];
        $currentUid = null;
        $currentFile = null;

        foreach (preg_split('/\r?\n/', $output) as $line) {
            $line = trim($line);

            if ($line === '') {
                continue;
            }

            if (preg_match('/^==>\s+(.+?)\s+<==$/', $line, $m)) {
                $path = $m[1];

                if (preg_match('/user-(\d+)\.slice\/(cpu\.stat|memory\.current|pids\.current)$/', $path, $pm)) {
                    $currentUid = (int)$pm[1];
                    $currentFile = $pm[2];
                    $result[$currentUid] = $result[$currentUid] ?? [
                        'cpuUsageUsec' => null,
                        'memoryBytes' => null,
                        'processCount' => null,
                    ];
                } else {
                    $currentUid = null;
                    $currentFile = null;
                }

                continue;
            }

            if ($currentUid === null) {
                continue;
            }

            switch ($currentFile) {
                case 'cpu.stat':
                    if (preg_match('/^usage_usec\s+(\d+)$/', $line, $m)) {
                        $result[$currentUid]['cpuUsageUsec'] = (int)$m[1];
                    }
                    break;
                case 'memory.current':
                    $result[$currentUid]['memoryBytes'] = ctype_digit($line) ? (int) $line : null;
                    break;
                case 'pids.current':
                    $result[$currentUid]['processCount'] = ctype_digit($line) ? (int) $line : null;
                    break;
            }
        }

        return $result;
    }
}
