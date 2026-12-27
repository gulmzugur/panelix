<?php

declare(strict_types=1);

namespace App\Module\Account\Service;

use App\Module\Account\Entity\Account;
use App\Module\Panel\Entity\Notification;
use App\Module\Panel\Service\EventQueue;
use App\Module\Panel\Service\Notifier;
use App\Module\Monitoring\Service\DomainStatistics;
use App\Shared\System\Command;
use App\Shared\System\CommandExecutor;
use App\Shared\System\Command\ServiceReloadCommand;
use App\Shared\System\Command\WriteFileCommand;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Hesap/site kaynak limitleri.
 *
 * - CPU/RAM/process: site user'ların systemd user slice'ına drop-in yazılır
 *   (/etc/systemd/system/user-<uid>.slice.d/panelix.conf) + daemon-reload.
 * - Disk kotası: du bazlı toplam kullanım kontrolü; aşımda Notification üretilir.
 * - Bant genişliği: limit aşımında domain'in nginx limit include'una
 *   limit_rate yazılır (throttle), limit altına dönünce kaldırılır.
 */
class Limits
{
    public const LIMITS_DIRECTORY = '/etc/nginx/limits';

    // Limit aşımında uygulanacak download throttling (KB/s)
    private const THROTTLE_RATE_KBPS = 256;

    private $commandExecutor;
    private $entityManager;
    private $domainStatistics;
    private $notifier;

    public function __construct(CommandExecutor $commandExecutor, EntityManagerInterface $entityManager, DomainStatistics $domainStatistics, Notifier $notifier)
    {
        $this->commandExecutor = $commandExecutor;
        $this->entityManager = $entityManager;
        $this->domainStatistics = $domainStatistics;
        $this->notifier = $notifier;
    }

    // -------------------------------------------------------------------------
    // CPU / RAM / Process (systemd user slice)
    // -------------------------------------------------------------------------

    /**
     * Hesabın tüm site user'larına kaynak limitlerini uygular.
     */
    public function apply(Account $account): void
    {
        $hasAnyLimit = $account->cpuQuotaPercent() !== null
            || $account->ramQuotaBytes() !== null
            || $account->maxProcesses() !== null;

        $domains = [];

        foreach ($account->domains() as $domain) {
            if ($domain->user() !== null) {
                $domains[] = $domain->user();
            }
        }

        foreach ($domains as $userName) {
            if ($hasAnyLimit) {
                $this->writeSliceDropIn($userName, $account);
            } else {
                $this->removeSliceDropIn($userName);
            }
        }

        $this->daemonReload();

        EventQueue::addEvent(EventQueue::EVENT_ACCOUNT_LIMITS_UPDATE, null, [
            'account' => $account->name(),
            'cpuQuotaPercent' => $account->cpuQuotaPercent(),
            'ramQuotaBytes' => $account->ramQuotaBytes(),
            'maxProcesses' => $account->maxProcesses(),
        ]);
    }

    private function writeSliceDropIn(string $userName, Account $account): void
    {
        $uid = $this->uid($userName);

        // UID çözülemeyen user'a slice yazılamaz; sessiz atlanır (domain kapatılmış olabilir)
        if ($uid === null) {
            return;
        }

        $directory = sprintf('/etc/systemd/system/user-%d.slice.d', $uid);
        $mkdirCommand = new \App\Shared\System\Command\CreateDirectoryCommand();
        $mkdirCommand->setDirectory($directory);

        try {
            $this->commandExecutor->execute($mkdirCommand, 10);
        } catch (\Exception $e) {
            // slice.d zaten var olabilir — hata yazımı engellemesin
        }

        $lines = ["[Slice]", "# Managed by Panelix — account limits"];

        if ($account->cpuQuotaPercent() !== null && $account->cpuQuotaPercent() > 0) {
            // systemd CPUQuota tek CPU bazlı yüzde değeridir (200% = 2 core)
            $lines[] = sprintf('CPUQuota=%d%%', $account->cpuQuotaPercent());
        }

        if ($account->ramQuotaBytes() !== null && $account->ramQuotaBytes() > 0) {
            $lines[] = sprintf('MemoryMax=%d', $account->ramQuotaBytes());
        }

        if ($account->maxProcesses() !== null && $account->maxProcesses() > 0) {
            $lines[] = sprintf('TasksMax=%d', $account->maxProcesses());
        }

        $writeFileCommand = new WriteFileCommand();
        $writeFileCommand->setFile(sprintf('%s/50-panelix.conf', $directory));
        $writeFileCommand->setContent(implode("\n", $lines) . "\n");
        $this->commandExecutor->execute($writeFileCommand, 10);
    }

    private function removeSliceDropIn(string $userName): void
    {
        $uid = $this->uid($userName);

        if ($uid === null) {
            return;
        }

        $deleteCommand = new \App\Shared\System\Command\DeleteFileCommand();
        $deleteCommand->setFile(sprintf('/etc/systemd/system/user-%d.slice.d/50-panelix.conf', $uid));

        try {
            $this->commandExecutor->execute($deleteCommand, 10);
        } catch (\Exception $e) {
        }
    }

    private function uid(string $userName): ?int
    {
        $command = new Command();
        $command->setName('UserId');
        $command->setCommand(sprintf('/usr/bin/sudo /usr/bin/id -u %s', escapeshellarg($userName)));

        try {
            $this->commandExecutor->execute($command, 10);
        } catch (\Exception $e) {
            return null;
        }

        return (int)trim($command->output() ?? '0') ?: null;
    }

    private function daemonReload(): void
    {
        $command = new Command();
        $command->setName('SystemdDaemonReload');
        $command->setCommand('/usr/bin/sudo /usr/bin/systemctl daemon-reload');

        try {
            $this->commandExecutor->execute($command, 60);
        } catch (\Exception $e) {
        }
    }

    // -------------------------------------------------------------------------
    // Disk kotası (soft enforcement: kontrol + notification)
    // -------------------------------------------------------------------------

    /**
     * Hesabın disk kullanımını kontrol eder; kota aşımında notification üretir.
     *
     * @return int|null kullanılan byte, kota yoksa null
     */
    public function check(Account $account): ?int
    {
        $quotaBytes = $account->diskQuotaBytes();

        if ($quotaBytes === null || $quotaBytes <= 0) {
            $this->quota($account, 'disk', 0, 0);

            return null;
        }

        $usedBytes = 0;

        foreach ($account->domains() as $domain) {
            $usedBytes += $this->domainStatistics->diskUsage($domain);
        }

        $this->quota($account, 'disk', $usedBytes, $quotaBytes);

        return $usedBytes;
    }

    // -------------------------------------------------------------------------
    // Bant genişliği limiti (nginx limit_rate throttle)
    // -------------------------------------------------------------------------

    /**
     * Aylık bant genişliği limitini kontrol eder ve throttle'ı uygular/kaldırır.
     */
    public function enforce(Account $account): void
    {
        $limitBytes = $account->bandwidthLimitBytes();

        if ($limitBytes === null || $limitBytes <= 0) {
            $this->quota($account, 'bandwidth', 0, 0);

            return;
        }

        $used = $this->domainStatistics->monthly($account);
        $exceeded = $used > $limitBytes;
        $this->quota($account, 'bandwidth', $used, $limitBytes);

        foreach ($account->domains() as $domain) {
            if ($domain->user() === null) {
                continue;
            }

            if ($exceeded) {
                $this->writeBandwidthThrottle($domain->getDomainName(), self::THROTTLE_RATE_KBPS);
            } else {
                $this->removeBandwidthThrottle($domain->getDomainName());
            }
        }
    }

    private function writeBandwidthThrottle(string $domainName, int $kbps): void
    {
        $directoryCommand = new \App\Shared\System\Command\CreateDirectoryCommand();
        $directoryCommand->setDirectory(self::LIMITS_DIRECTORY);

        try {
            $this->commandExecutor->execute($directoryCommand, 10);
        } catch (\Exception $e) {
        }

        $writeFileCommand = new WriteFileCommand();
        $writeFileCommand->setFile(sprintf('%s/%s.conf', self::LIMITS_DIRECTORY, $domainName));
        $writeFileCommand->setContent(sprintf("# Panelix bandwidth limit\nlimit_rate %dk;\nlimit_rate_after 1m;\n", $kbps));
        $this->commandExecutor->execute($writeFileCommand, 10);
    }

    private function removeBandwidthThrottle(string $domainName): void
    {
        // include dosyası boş kalır (silinirse nginx include hatası verir)
        $writeFileCommand = new WriteFileCommand();
        $writeFileCommand->setFile(sprintf('%s/%s.conf', self::LIMITS_DIRECTORY, $domainName));
        $writeFileCommand->setContent('');
        $this->commandExecutor->execute($writeFileCommand, 10);
    }

    /**
     * Throttle yazıldıktan sonra çağrılır (cron sonunda tek reload).
     */
    public function reloadNginx(): void
    {
        $reloadCommand = new ServiceReloadCommand();
        $reloadCommand->setService('nginx');

        try {
            $this->commandExecutor->execute($reloadCommand, 30);
        } catch (\Exception $e) {
        }
    }

    // -------------------------------------------------------------------------
    // Bildirim
    // -------------------------------------------------------------------------

    private function quota(Account $account, string $type, int $used, int $limit): void
    {
        $source = $account->uuid().':'.$type;
        $existing = $this->entityManager->getRepository(Notification::class)->findOneBy(['source' => $source]);
        if ($used <= $limit) {
            if ($existing !== null) {
                $existing->setSource(null);
                $this->entityManager->flush();
            }

            return;
        }
        if ($existing !== null) {
            return;
        }

        $notification = new Notification();
        $notification->setSource($source);
        $notification->setTitle(sprintf('%s-quota-%s', $account->name(), $type));
        $notification->setType(Notification::TYPE_WARNING);
        $notification->setMessage(sprintf(
            'Account "%s" %s quota exceeded (used: %s, limit: %s)',
            $account->name(),
            $type,
            $used > 0 ? round($used / 1024 / 1024) . ' MB' : '-',
            round($limit / 1024 / 1024) . ' MB'
        ));

        $this->entityManager->persist($notification);
        $this->entityManager->flush();

        EventQueue::account(EventQueue::EVENT_ACCOUNT_QUOTA_EXCEEDED, $account, null, ['type' => $type, 'used' => $used, 'limit' => $limit]);

        // Dış kanallara da bildir (SMTP/Telegram/Slack — yapılandırıldıysa)
        $this->notifier->notify(
            sprintf('Quota exceeded: %s (%s)', $account->name(), $type),
            $notification->message() ?? '',
            event: $type === 'disk' ? 'disk_usage' : null,
        );
    }
}