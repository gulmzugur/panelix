<?php

declare(strict_types=1);

namespace App\Module\CronJob\Service;

use App\Module\Account\Service\Accounts;
use App\Module\CronJob\Entity\CronJob;
use App\Module\Site\Entity\Domain;
use App\Shared\Database\Uuid;
use App\Shared\System\Command\ChmodCommand;
use App\Shared\System\Command\DeleteFileCommand;
use App\Shared\System\Command\WriteFileCommand;
use App\Shared\System\CommandExecutor;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Cron job yönetimi — /etc/cron.d/panelix-site-<uuid>.
 */
final class Crontab
{
    private const HEADER = "# Created by Panelix\n";

    private const PREFIX = self::HEADER."MAILTO=\"\"\n\n";

    public function __construct(
        private readonly Accounts $accounts,
        private readonly CommandExecutor $commandExecutor,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function site(string $account, string $domain): Domain
    {
        return $this->accounts->site($account, $domain);
    }

    public function find(Domain $site, string $uuid): ?CronJob
    {
        $uuid = Uuid::parse($uuid);
        if ($uuid === null) {
            return null;
        }

        return $this->entityManager->getRepository(CronJob::class)->findOneBy([
            'domain' => $site,
            'uuid' => $uuid,
        ]);
    }

    public function save(CronJob $job): void
    {
        $this->publish($job, false);
    }

    public function delete(CronJob $job): void
    {
        $this->publish($job, true);
    }

    private function publish(CronJob $job, bool $delete): void
    {
        $site = $job->domain() ?? throw new \LogicException('Görev bir siteye bağlı olmalıdır.');

        $file = null;
        try {
            $this->entityManager->getConnection()->transactional(function () use ($job, $site, $delete, &$file): void {
                if ($delete) {
                    $this->entityManager->remove($job);
                } else {
                    $this->check($job);
                    $this->entityManager->persist($job);
                }

                $this->entityManager->flush();
                $file = $this->write($site);
                $this->permissions($file);
            });
        } catch (\Throwable $error) {
            $this->entityManager->clear();
            if ($file !== null) {
                // Dosya değiştiyse geri alınmış görev listesini yeniden yayımla.
                $this->permissions($this->write($site));
            }

            throw $error;
        }
    }

    public function remove(Domain $site): void
    {
        $file = $this->path($site);
        if (!is_file($file)) {
            return;
        }

        $delete = new DeleteFileCommand();
        $delete->setFile($file);
        $this->commandExecutor->execute($delete, 10);
    }

    public function prepareRestore(Domain $site, string $source): \Closure
    {
        $this->path($site);
        $content = file_get_contents($source);
        if ($content === false || !str_starts_with($content, self::PREFIX)
            || !str_ends_with($content, "\n")) {
            throw new \InvalidArgumentException('Geçersiz görev dosyası.');
        }

        foreach (explode("\n", substr($content, strlen(self::PREFIX))) as $line) {
            if ($line === '') {
                continue;
            }
            if (preg_match('/^MAILTO="([^"]*)"$/D', $line, $match)) {
                $this->checkEmail($match[1]);
                continue;
            }

            $parts = explode(' ', $line, 7);
            if (count($parts) !== 7 || $parts[5] !== $site->user()) {
                throw new \InvalidArgumentException('Görev site kullanıcısıyla eşleşmiyor.');
            }

            $job = new CronJob();
            $job->setSchedule(...array_slice($parts, 0, 5));
            $job->setCommand($parts[6]);
            $this->check($job);
        }

        return function () use ($site, $content): void {
            $file = $this->path($site);
            $this->store($file, $content);
            $this->permissions($file);
        };
    }

    public function path(Domain $site): string
    {
        $user = $site->user();
        if (in_array($user, ['root', 'panelix'], true) || !preg_match('/^[a-z_][a-z0-9_-]*$/iD', (string) $user)) {
            throw new \RuntimeException('Geçersiz site kullanıcısı.');
        }

        // Eski görevleri yalnızca Panelix başlığı varsa aynı dosyada yönet.
        $legacy = '/etc/cron.d/'.$user;
        $file = '/etc/cron.d/panelix-site-'.$site->uuid();
        if (!file_exists($file) && !is_link($file) && !is_link($legacy)
            && is_file($legacy) && is_readable($legacy)
            && file_get_contents($legacy, false, null, 0, strlen(self::HEADER)) === self::HEADER) {
            return $legacy;
        }

        if (is_link($file) || (file_exists($file) && (!is_file($file) || !is_readable($file)
            || file_get_contents($file, false, null, 0, strlen(self::HEADER)) !== self::HEADER))) {
            throw new \RuntimeException('Görev dosyası Panelix tarafından yönetilmiyor.');
        }

        return $file;
    }

    private function write(Domain $domain): string
    {
        $file = $this->path($domain);
        $user = $domain->user();
        $jobs = $this->entityManager->getRepository(CronJob::class)->findBy(
            ['domain' => $domain, 'isActive' => true],
            ['id' => 'ASC'],
        );
        $content = self::PREFIX;
        $recipient = '';
        foreach ($jobs as $job) {
            $this->check($job);
            // MAILTO sonraki satırlar için de geçerlidir.
            $email = $job->notificationEmail() ?? '';
            if ($recipient !== $email) {
                $content .= sprintf("MAILTO=\"%s\"\n", $email);
                $recipient = $email;
            }
            $content .= sprintf("%s %s %s\n", implode(' ', $job->schedule()), $user, $job->command());
        }

        $this->store($file, $content);

        return $file;
    }

    private function store(string $file, string $content): void
    {
        $write = new WriteFileCommand();
        $write->setFile($file);
        $write->setContent($content);
        $this->commandExecutor->execute($write, 10);
    }

    private function permissions(string $file): void
    {
        $chmod = new ChmodCommand();
        $chmod->setFile($file);
        $chmod->setPermissions('644');
        $this->commandExecutor->execute($chmod, 5);
    }

    private function check(CronJob $job): void
    {
        $command = $job->command() ?? '';
        $this->checkEmail($job->notificationEmail() ?? '');
        if (!$this->validate($job->schedule()) || '' === trim($command) || preg_match('/[\r\n\x00]/', $command)) {
            throw new \InvalidArgumentException('Zamanlama veya komut geçersiz.');
        }
    }

    private function checkEmail(string $email): void
    {
        if ($email !== '' && (!filter_var($email, FILTER_VALIDATE_EMAIL) || str_contains($email, '"'))) {
            throw new \InvalidArgumentException('E-posta adresi geçersiz.');
        }
    }

    private function validate(array $parts): bool
    {
        $ranges = [
            'minute' => [0, 59],
            'hour' => [0, 23],
            'dayOfMonth' => [1, 31],
            'month' => [1, 12],
            'dayOfWeek' => [0, 7],
        ];
        foreach ($ranges as $field => [$min, $max]) {
            $part = $parts[$field] ?? null;
            if (!is_string($part) || strlen($part) > 32) {
                return false;
            }
            foreach (explode(',', $part) as $item) {
                if (preg_match('/^\*(?:\/([0-9]+))?$/D', $item, $match)) {
                    $step = (int) ($match[1] ?? 1);
                    if ($step < 1 || $step > $max) {
                        return false;
                    }

                    continue;
                }

                if (!preg_match('/^([0-9]+)(?:-([0-9]+))?$/D', $item, $match)) {
                    return false;
                }
                $from = (int) $match[1];
                $to = (int) ($match[2] ?? $match[1]);
                if ($from < $min || $to > $max || $from > $to) {
                    return false;
                }
            }
        }

        return true;
    }
}
