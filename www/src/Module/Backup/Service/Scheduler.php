<?php

declare(strict_types=1);

namespace App\Module\Backup\Service;

use App\Module\Backup\Entity\BackupPlan;
use App\Module\Backup\Entity\BackupPlanRun;
use App\Module\Backup\Service\Destination\S3Destination;
use App\Module\Panel\Service\EventQueue;
use App\Module\Panel\Service\Notifier;
use App\Module\Site\Entity\Domain;
use App\Shared\System\Command;
use App\Shared\System\Command\CheckIfFileExistsCommand;
use App\Shared\System\Command\CreateDirectoryCommand;
use App\Shared\System\CommandExecutor;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Backup planlama katmanı: schedule + retention + local/sftp
 * hedef. backup:plans:run (cron: 5 dakikada bir) runDue çağırır; manuel
 * çalıştırma backup:plan:run --plan.
 *
 * SFTP hedefi parolasız anahtar doğrulaması kullanır: /opt/panelix/.ssh/
 * id_ed25519 yoksa otomatik üretilir (backup:key:init ile
 * public key sağlayıcı hesaba eklenir).
 */
class Scheduler
{
    private const SSH_KEY_PATH = '/opt/panelix/.ssh/id_ed25519';

    private $entityManager;
    private $archiver;
    private $commandExecutor;
    private $cronMatcher;
    private $notifier;
    private $s3Destination;

    public function __construct(
        EntityManagerInterface $entityManager,
        Archiver $archiver,
        ?CommandExecutor $commandExecutor = null,
        ?CronExpressionMatcher $cronMatcher = null,
        ?Notifier $notifier = null,
        ?S3Destination $s3Destination = null,
        private ?\App\Module\Backup\Service\Destination\DriveDestination $drive = null,
    ) {
        $this->entityManager = $entityManager;
        $this->archiver = $archiver;
        $this->commandExecutor = $commandExecutor ?? new CommandExecutor();
        $this->cronMatcher = $cronMatcher ?? new CronExpressionMatcher();
        $this->notifier = $notifier;
        $this->s3Destination = $s3Destination ?? new S3Destination($this->commandExecutor);
    }

    /**
     * Vakti gelen tüm etkin planları çalıştırır (cron backup:plans:run).
     *
     * @return int çalıştırılan plan sayısı
     */
    public function runDue(): int
    {
        $plans = $this->entityManager->getRepository(BackupPlan::class)->findBy(['enabled' => true]);
        $now = new \DateTimeImmutable('now');
        $ran = 0;

        foreach ($plans as $plan) {
            if (!$this->due($plan, $now)) {
                continue;
            }

            $this->run($plan);
            $ran++;
        }

        return $ran;
    }

    public function due(BackupPlan $plan, \DateTimeImmutable $now): bool
    {
        $lastRun = $plan->lastRun();

        if ($lastRun === null) {
            // Hiç çalışmadı — createdAt'tan beri vakti geldiyse due
            $lastRun = \DateTimeImmutable::createFromInterface($plan->created() ?? $now);
        }

        return $this->cronMatcher->dueBetween($plan->schedule(), \DateTimeImmutable::createFromInterface($lastRun), $now);
    }

    /** @return array{account: ?int, payload: array} */
    public function target(BackupPlan $plan): array
    {
        $site = $plan->site();
        $account = $plan->account();
        $valid = match ($plan->scope()) {
            BackupPlan::SCOPE_DOMAIN => $site !== null && $plan->covers($site),
            BackupPlan::SCOPE_ACCOUNT => $account !== null && $site === null,
            BackupPlan::SCOPE_ALL => $account === null && $site === null,
            default => false,
        };
        if (!$valid) {
            throw new \DomainException('Plan kapsamı kayıtlı hesap ve siteyle eşleşmiyor.');
        }

        return [
            'account' => $account?->id(),
            'payload' => [
                'plan' => $plan->uuid(),
                'scope' => $plan->scope(),
                'account' => $account?->uuid(),
                'site' => $site?->uuid(),
            ],
        ];
    }

    /**
     * Planı çalıştırır: domain backup'ları → (sftp ise) yükleme →
     * retention (yerel + uzak) → BackupPlanRun kaydı.
     *
     * @return BackupPlanRun
     */
    public function run(BackupPlan $plan, ?\Closure $heartbeat = null): BackupPlanRun
    {
        $startedAt = new \DateTime('now');
        $run = new BackupPlanRun();
        $run->setPlan($plan);
        $run->setStartedAt($startedAt);
        $run->setStatus(BackupPlanRun::STATUS_RUNNING);
        $this->entityManager->persist($run);
        $this->entityManager->flush();

        $messages = [];
        $files = [];
        $status = BackupPlanRun::STATUS_SUCCESS;

        try {
            if (($plan->destination() === BackupPlan::DESTINATION_SFTP && !$plan->sftpConfigured())
                || ($plan->destination() === BackupPlan::DESTINATION_S3 && !$plan->s3Configured())) {
                throw new \RuntimeException('Yedek hedefi eksik.');
            }
            $domains = $this->resolve($plan);

            if ($domains === []) {
                throw new \RuntimeException('Plan kapsamına giren site yok.');
            }

            foreach ($domains as $domain) {
                $heartbeat?->__invoke();
                $file = $this->archiver->create($domain);
                $heartbeat?->__invoke();
                $files[] = basename($file);
                $messages[] = sprintf('%s: %s', $domain->getDomainName(), basename($file));

                if ($plan->destination() === 'drive') {
                    if (!$this->drive) {
                        throw new \RuntimeException('Google Drive kullanılamıyor.');
                    }
                    $this->drive->upload($plan, $domain, $file);
                    $messages[] = $domain->getDomainName().': Google Drive aktarımı doğrulandı.';
                } elseif ($plan->sftpConfigured()) {
                    $this->ensureKey();
                    $this->checkSftp($plan);
                    $this->uploadToSftp($plan, $file);
                    $messages[] = sprintf('%s: uploaded to %s@%s:%s', $domain->getDomainName(), $plan->sftpUser(), $plan->sftpHost(), $plan->sftpPath());
                } elseif ($plan->s3Configured()) {
                    $this->s3Destination->upload($plan, $file);
                    $messages[] = sprintf('%s: uploaded to s3://%s', $domain->getDomainName(), $plan->s3Bucket());
                }

                $heartbeat?->__invoke();
                $this->applyLocalRetention($plan, $domain);
            }

            if ($plan->sftpConfigured()) {
                foreach ($domains as $domain) {
                    $heartbeat?->__invoke();
                    $this->applyRemoteRetention($plan, $domain);
                }
            } elseif ($plan->s3Configured()) {
                foreach ($domains as $domain) {
                    $heartbeat?->__invoke();
                    $this->s3Destination->applyRetention($plan, $domain);
                }
            }
        } catch (\Exception $e) {
            $status = BackupPlanRun::STATUS_FAILED;
            $messages[] = 'Yedekleme başarısız. Hedefi ve erişim izinlerini kontrol edin.';

            if ($this->notifier !== null) {
                $this->notifier->notify(
                    sprintf('Backup plan failed: %s', $plan->name()),
                    end($messages),
                    'error',
                    'backup',
                );
            }
        }

        $finishedAt = new \DateTime('now');

        $run->setStatus($status);
        $run->setFinishedAt($finishedAt);
        $run->setFiles($files);
        $run->setMessage(implode("\n", $messages));
        $run->setDuration($finishedAt->getTimestamp() - $startedAt->getTimestamp());

        $plan->setLastRunAt($finishedAt);
        $this->entityManager->flush();

        EventQueue::addEvent(EventQueue::EVENT_BACKUP_CREATE, null, [
            'type' => 'plan-run',
            'plan' => $plan->name(),
            'status' => $status,
            'files' => $files,
        ]);

        return $run;
    }

    /**
     * Plan kapsamındaki domain'ler (all / account / domain).
     */
    public function resolve(BackupPlan $plan): array
    {
        $this->target($plan);
        if ($plan->site() !== null) {
            return [$plan->site()];
        }

        $criteria = $plan->account() ? ['account' => $plan->account()] : [];

        return $this->entityManager->getRepository(Domain::class)->findBy($criteria, ['domainName' => 'ASC']);
    }

    private function applyLocalRetention(BackupPlan $plan, Domain $domain): void
    {
        if ($plan->keepLocal() <= 0) {
            return;
        }

        $files = array_column($this->archiver->list(), 'file');
        foreach (ArchiveName::expired($domain, $files, $plan->keepLocal()) as $file) {
            $this->archiver->delete($file);
        }
    }

    private function applyRemoteRetention(BackupPlan $plan, Domain $domain): void
    {
        if ($plan->keepRemote() <= 0) {
            return;
        }

        $pattern = ArchiveName::prefix($domain).'*.tar.gz';
        $output = $this->remote($plan, 'find . -maxdepth 1 -type f -name '.escapeshellarg($pattern).' -print0');
        $expired = ArchiveName::expired($domain, explode("\0", $output), $plan->keepRemote(), './');
        foreach (array_chunk($expired, 100) as $batch) {
            $this->remote($plan, 'rm -f -- '.implode(' ', array_map('escapeshellarg', $batch)));
        }
    }

    private function remote(BackupPlan $plan, string $operation): string
    {
        $command = new Command();
        $command->setName('BackupRemoteRetention');
        $command->setCommand(sprintf(
            '/usr/bin/sudo /usr/bin/ssh -p %d -i %s -o StrictHostKeyChecking=yes -o BatchMode=yes %s %s',
            (int) ($plan->sftpPort() ?? 22),
            escapeshellarg(self::SSH_KEY_PATH),
            escapeshellarg($this->sftp($plan)),
            escapeshellarg('cd '.escapeshellarg($plan->sftpPath()).' && '.$operation)
        ));
        $this->commandExecutor->execute($command, 60);

        return $command->output() ?? '';
    }

    /**
     * Backup dosyasını sftp hedefine yükler (scp, anahtar tabanlı).
     */
    private function uploadToSftp(BackupPlan $plan, string $file): void
    {
        $command = new Command();
        $command->setName('BackupSftpUpload');
        $command->setCommand(sprintf(
            '/usr/bin/sudo /usr/bin/scp -P %d -i %s -o StrictHostKeyChecking=yes -o BatchMode=yes %s %s:%s/',
            (int)($plan->sftpPort() ?? 22),
            escapeshellarg(self::SSH_KEY_PATH),
            escapeshellarg($file),
            escapeshellarg($this->sftp($plan)),
            escapeshellarg(rtrim((string)$plan->sftpPath(), '/'))
        ));

        $this->commandExecutor->execute($command, 1800);
    }

    private function sftp(BackupPlan $plan): string
    {
        return sprintf('%s@%s', $plan->sftpUser(), $plan->sftpHost());
    }

    /**
     * Backup SSH anahtarının varlığını garanti eder; yoksa ed25519 üretir.
     *
     * @return string public key (yeni üretildiyse)
     */
    public function ensureKey(): string
    {
        $mkdirCommand = new CreateDirectoryCommand();
        $mkdirCommand->setDirectory(dirname(self::SSH_KEY_PATH));

        try {
            $this->commandExecutor->execute($mkdirCommand, 10);
        } catch (\Exception $e) {
        }

        $checkCommand = new CheckIfFileExistsCommand();
        $checkCommand->setFile(self::SSH_KEY_PATH);

        try {
            $this->commandExecutor->execute($checkCommand, 10);

            return ''; // anahtar mevcut
        } catch (\Exception $e) {
        }

        $keygenCommand = new Command();
        $keygenCommand->setName('BackupSshKeygen');
        $keygenCommand->setCommand(sprintf(
            '/usr/bin/sudo /usr/bin/ssh-keygen -t ed25519 -N %s -f %s -C %s && /usr/bin/sudo /bin/cat %s.pub',
            escapeshellarg(''),
            escapeshellarg(self::SSH_KEY_PATH),
            escapeshellarg('panelix-backup'),
            escapeshellarg(self::SSH_KEY_PATH)
        ));

        $this->commandExecutor->execute($keygenCommand, 30);

        return (string)$keygenCommand->output();
    }

    public function checkSftp(BackupPlan $plan): void
    {
        if (!$plan->sftpConfigured() || !preg_match('/^[a-zA-Z0-9][a-zA-Z0-9._-]*@[a-zA-Z0-9][a-zA-Z0-9.-]*$/D', $this->sftp($plan))
            || !preg_match('#^/[A-Za-z0-9._/-]+$#D', $plan->sftpPath()) || str_contains($plan->sftpPath(), '..')) {
            throw new \InvalidArgumentException();
        }
        $command = new Command();
        $command->setName('BackupTargetCheck');
        $command->setCommand(sprintf(
            '/usr/bin/sudo -n /usr/bin/ssh -o BatchMode=yes -o StrictHostKeyChecking=yes -o ConnectTimeout=8 -p %d -i %s %s %s',
            $plan->sftpPort(), escapeshellarg(self::SSH_KEY_PATH), escapeshellarg($this->sftp($plan)),
            escapeshellarg('test -d '.$plan->sftpPath().' && test -w '.$plan->sftpPath())
        ));
        $this->commandExecutor->execute($command, 15);
    }
}
