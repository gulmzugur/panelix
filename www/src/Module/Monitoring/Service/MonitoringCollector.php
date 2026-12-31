<?php

declare(strict_types=1);

namespace App\Module\Monitoring\Service;

use App\Module\Monitoring\Entity\InstanceCpu;
use App\Module\Monitoring\Entity\InstanceDiskUsage;
use App\Module\Monitoring\Entity\InstanceLoadAverage;
use App\Module\Monitoring\Entity\InstanceMemory;
use App\Module\Monitoring\Entity\InstanceNetwork;
use App\Module\Panel\Service\Notifications;
use App\Shared\System\Command;
use App\Shared\System\CommandExecutor;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Sistem metriklerini toplar ve instance_* tablolarına yazar.
 * Cron ile dakikada bir çağrılır.
 */
class MonitoringCollector
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly CommandExecutor $commandExecutor,
    ) {
    }

    public function collectAll(): void
    {
        $time = new \DateTimeImmutable();
        $memory = $this->readMemInfo();
        $this->collectCpu($time, $memory);
        if ($memory !== []) {
            $this->collectMemory($time, $memory);
        }
        $this->collectDiskUsage($time);
        $this->checkCoreServices();
        $this->collectLoadAverage($time);
        $this->collectNetwork($time);
        $this->entityManager->flush();
    }

    private function collectCpu(\DateTimeImmutable $time, array $mem): void
    {
        $before = $this->cpuTimes();
        usleep(200000);
        $after = $this->cpuTimes();
        if (!isset($before['cpu'], $after['cpu'])) {
            return;
        }
        $cores = [];
        $wait = null;
        foreach ($after as $key => $current) {
            if (!isset($before[$key])) {
                continue;
            }
            $delta = array_sum($current) - array_sum($before[$key]);
            if ($delta <= 0) {
                continue;
            }
            $idle = $current[3] - $before[$key][3];
            $io = max(0, $current[4] - $before[$key][4]);
            $cores[$key] = min(100, max(0, (int)round(100 * (1 - ($idle + $io) / $delta))));
            if ($key === 'cpu') {
                $wait = round($io * 100 / $delta, 1);
            }
        }
        if (!isset($cores['cpu'])) {
            return;
        }
        $value = $cores['cpu'];
        unset($cores['cpu']);

        $instanceCpu = new InstanceCpu();
        $instanceCpu->setValue($value);
        $instanceCpu->setDetails([
            'cores' => $cores, 'wait' => $wait, 'disk' => $this->diskCounters(),
            'cache' => $mem['cache'] ?? null, 'swapTotal' => $mem['swapTotal'] ?? null,
        ]);
        $instanceCpu->setCreatedAt($time);
        $this->entityManager->persist($instanceCpu);
    }

    private function collectMemory(\DateTimeImmutable $time, array $memInfo): void
    {
        $instanceMemory = new InstanceMemory();
        $instanceMemory->setUsed($memInfo['used'] ?? 0);
        $instanceMemory->setAvailable($memInfo['available'] ?? 0);
        $instanceMemory->setSwapUsed($memInfo['swapUsed'] ?? 0);
        $instanceMemory->setCreatedAt($time);

        $this->entityManager->persist($instanceMemory);
    }

    private function collectDiskUsage(\DateTimeImmutable $time): void
    {
        $command = new Command();
        $command->setName('DiskUsage');
        $command->setCommand("/bin/df -kP / | /usr/bin/tail -n 1");

        try {
            $this->commandExecutor->execute($command, 10);
        } catch (\Exception $e) {
            return;
        }

        $parts = preg_split('/\s+/', trim($command->output() ?? ''));

        if (count($parts) < 6 || !ctype_digit($parts[2]) || !ctype_digit($parts[3])) {
            return;
        }

        $instanceDiskUsage = new InstanceDiskUsage();
        $instanceDiskUsage->setFileSystem($parts[0]);
        $instanceDiskUsage->setUsedBytes(((int)$parts[2]) * 1024);
        $instanceDiskUsage->setAvailableBytes(((int)$parts[3]) * 1024);
        $instanceDiskUsage->setCreatedAt($time);

        $this->entityManager->persist($instanceDiskUsage);
        if (preg_match('/^(\d+)%$/', $parts[4], $matches)) {
            $percent = (int) $matches[1];
            Notifications::incident($this->entityManager->getConnection(), 'disk_usage', 'root-disk', $percent > 80,
                $percent > 80 ? 'Disk kullanımı yüksek' : 'Disk kullanımı normale döndü', '/ · %'.$percent);
        }
    }

    private function checkCoreServices(): void
    {
        $command = new Command();
        $command->setName('CoreServiceStatus');
        $command->setCommand('/usr/bin/systemctl show --property=Id,ActiveState nginx.service panelix-fpm.service panelix-terminal.service');
        try {
            $this->commandExecutor->execute($command, 5);
        } catch (\RuntimeException) {
            return;
        }
        foreach (preg_split('/\R\R/', trim((string) $command->output())) as $block) {
            if (!preg_match('/^Id=(nginx|panelix-fpm|panelix-terminal)\.service$/m', $block, $service)
                || !preg_match('/^ActiveState=(active|failed|inactive)$/m', $block, $state)) {
                continue;
            }
            $down = $state[1] !== 'active';
            Notifications::incident($this->entityManager->getConnection(), 'service_down', $service[1], $down,
                $down ? 'Servis çalışmıyor' : 'Servis tekrar çalışıyor', $service[1]);
        }
    }

    private function collectLoadAverage(\DateTimeImmutable $time): void
    {
        $load = function_exists('sys_getloadavg') ? sys_getloadavg() : false;

        if ($load === false) {
            // /proc/loadavg fallback
            $content = @file_get_contents('/proc/loadavg');
            if (!$content) {
                return;
            }
            $parts = preg_split('/\s+/', trim($content));
            $load = [(float)($parts[0] ?? 0), (float)($parts[1] ?? 0), (float)($parts[2] ?? 0)];
        }

        $instanceLoadAverage = new InstanceLoadAverage();
        $instanceLoadAverage->setLoad1((float)$load[0]);
        $instanceLoadAverage->setLoad5((float)$load[1]);
        $instanceLoadAverage->setLoad15((float)$load[2]);
        $instanceLoadAverage->setCreatedAt($time);

        $this->entityManager->persist($instanceLoadAverage);
    }

    private function collectNetwork(\DateTimeImmutable $time): void
    {
        $content = @file_get_contents('/proc/net/dev');

        if ($content === false) {
            return;
        }

        $rxTotal = 0;
        $txTotal = 0;

        foreach (preg_split('/\r?\n/', $content) as $line) {
            if (!str_contains($line, ':')) {
                continue;
            }

            [$iface, $stats] = explode(':', $line, 2);
            $iface = trim($iface);

            if ($iface === 'lo' || str_starts_with($iface, 'docker') || str_starts_with($iface, 'veth')) {
                continue;
            }

            $parts = preg_split('/\s+/', trim($stats));
            $rxTotal += (int)($parts[0] ?? 0);
            $txTotal += (int)($parts[8] ?? 0);
        }

        $instanceNetwork = new InstanceNetwork();
        $instanceNetwork->setRxBytes($rxTotal);
        $instanceNetwork->setTxBytes($txTotal);
        $instanceNetwork->setCreatedAt($time);

        $this->entityManager->persist($instanceNetwork);
    }

    /**
     * /proc/stat'tan CPU kullanım yüzdesi (iki örnek arası delta).
     */
    private function cpuTimes(): array
    {
        $times = [];
        foreach (@file('/proc/stat', FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            if (preg_match('/^(cpu\d*)\s+(.+)$/', $line, $parts)) {
                $ticks = array_slice(preg_split('/\s+/', trim($parts[2])), 0, 8);
                if (count($ticks) >= 5) {
                    $times[$parts[1]] = array_map('intval', $ticks);
                }
            }
        }

        return $times;
    }

    /** Fiziksel diskleri bir kez say, bölümleri ve sanal katmanları atla. */
    private function diskCounters(): ?array
    {
        $read = $write = 0;
        $found = false;
        foreach (glob('/sys/block/*/stat') ?: [] as $file) {
            if (!is_dir(dirname($file).'/device')) {
                continue;
            }
            $fields = preg_split('/\s+/', trim(@file_get_contents($file) ?: ''));
            if (count($fields) >= 7) {
                $read += (int)$fields[2] * 512;
                $write += (int)$fields[6] * 512;
                $found = true;
            }
        }

        return $found ? [$read, $write] : null;
    }

    private function readMemInfo(): array
    {
        $content = @file_get_contents('/proc/meminfo');

        if ($content === false) {
            return [];
        }

        $values = [];
        preg_match_all('/^(\w+):\s+(\d+)\s+kB$/m', $content, $matches, PREG_SET_ORDER);

        foreach ($matches as $match) {
            $values[$match[1]] = (int)$match[2] * 1024;
        }

        if (!isset($values['MemTotal'], $values['MemAvailable'])) {
            return [];
        }
        $memTotal = $values['MemTotal'];
        $memAvailable = $values['MemAvailable'];

        return [
            'cache' => ($values['Cached'] ?? 0) + ($values['Buffers'] ?? 0),
            'swapTotal' => $values['SwapTotal'] ?? 0,
            'used' => max(0, $memTotal - $memAvailable),
            'available' => $memAvailable,
            'swapUsed' => max(0, ($values['SwapTotal'] ?? 0) - ($values['SwapFree'] ?? 0)),
        ];
    }
}