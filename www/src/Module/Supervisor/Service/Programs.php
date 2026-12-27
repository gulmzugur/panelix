<?php

declare(strict_types=1);

namespace App\Module\Supervisor\Service;

use App\Module\Monitoring\Command\TailCommand;
use App\Module\Site\Entity\Domain;
use App\Module\Supervisor\Entity\SupervisorProcess;
use App\Shared\Database\Uuid;
use App\Shared\System\Command;
use App\Shared\System\Command\CreateDirectoryCommand;
use App\Shared\System\Command\DeleteFileCommand;
use App\Shared\System\Command\WriteFileCommand;
use App\Shared\System\CommandExecutor;
use App\Shared\System\Template;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Supervisor program yönetimi — her process, site kullanıcısı altında çalışır.
 * Config dosyası: /etc/supervisor/conf.d/panelix-<domain>-<name>.conf
 */
class Programs
{
    private const NAME = '/^[A-Za-z0-9_-]{1,64}$/D';
    private const CONF_DIR = '/etc/supervisor/conf.d';

    public function __construct(
        private readonly CommandExecutor $commandExecutor,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function find(Domain $site, string $uuid): ?SupervisorProcess
    {
        $uuid = Uuid::parse($uuid);
        if ($uuid === null) {
            return null;
        }

        return $this->entityManager->getRepository(SupervisorProcess::class)->findOneBy([
            'domain' => $site,
            'uuid' => $uuid,
        ]);
    }

    public function create(Domain $site, string $name): SupervisorProcess
    {
        $name = trim($name);
        if (!$site->user()) {
            throw new \InvalidArgumentException('Site kullanıcısı gerekli.');
        }
        if ($this->entityManager->getRepository(SupervisorProcess::class)->count(['domain' => $site, 'name' => $name])) {
            throw new \InvalidArgumentException('Bu sitede aynı adlı bir süreç zaten var.');
        }

        $process = new SupervisorProcess();
        $process->setDomain($site);
        $process->setUserName($site->user());
        $process->setName($name);

        return $process;
    }

    public function delete(SupervisorProcess $process): void
    {
        $this->publish($process, true);
    }

    public function save(SupervisorProcess $process): void
    {
        $this->publish($process, false);
    }

    private function publish(SupervisorProcess $process, bool $delete): void
    {
        $site = $process->domain() ?? throw new \InvalidArgumentException('Site gerekli.');
        $name = $process->name();
        $changed = false;
        try {
            $this->entityManager->getConnection()->transactional(function () use ($site, $process, $name, $delete, &$changed): void {
                if ($delete) {
                    $this->entityManager->remove($process);
                } else {
                    $this->validate($site, $process);
                    $this->entityManager->persist($process);
                }
                $this->entityManager->flush();

                if ($delete) {
                    $this->deleteFile($site, $name);
                } else {
                    $this->writeFile($site, $process);
                }
                $changed = true;
                $this->reload();
            });
        } catch (\Throwable $error) {
            $this->entityManager->clear();
            if ($changed) {
                // Dosya adı siteye ve süreç adına bağlı. Geri alınmış kaydı yeniden oku.
                $previous = $this->entityManager->getRepository(SupervisorProcess::class)->findOneBy([
                    'domain' => $site,
                    'name' => $name,
                ]);
                if ($previous === null) {
                    $this->remove($site, $name);
                } else {
                    $this->write($previous->domain(), $previous);
                }
            }

            throw $error;
        }
    }

    public function write(Domain $domain, SupervisorProcess $process): void
    {
        $this->validate($domain, $process);
        $this->writeFile($domain, $process);
        $this->reload();
    }

    public function remove(Domain $domain, string $processName): void
    {
        $this->deleteFile($domain, $processName);
        $this->reload();
    }

    private function validate(Domain $domain, SupervisorProcess $process): void
    {
        $directory = $process->workdir() ?: $domain->userHome();
        if ($process->domain() !== $domain || $process->user() !== $domain->user() || $process->user() === 'root'
            || !preg_match('/^[a-z_][a-z0-9_-]*$/iD', (string) $process->user())
            || !preg_match(self::NAME, (string) $process->name())
            || !str_starts_with($directory.'/', $domain->userHome().'/') || str_contains($directory, '..')
            || preg_match('/[\r\n\x00]/', $directory.$process->command()) || trim((string) $process->command()) === ''
            || $process->stopTimeout() < 1 || mb_strlen($directory) > 255
            || $process->numProcs() < 1 || $process->numProcs() > 32) {
            throw new \InvalidArgumentException('Geçersiz Supervisor programı.');
        }
    }

    private function writeFile(Domain $domain, SupervisorProcess $process): void
    {
        $directory = $process->workdir() ?: $domain->userHome();
        $programName = $this->program($domain, $process->name());
        $logDir = sprintf('%s/logs/supervisor', $domain->userHome());

        $mkdirCommand = new CreateDirectoryCommand();
        $mkdirCommand->setDirectory($logDir);
        $this->commandExecutor->execute($mkdirCommand, 10);

        $restart = ($domain->runtimeOptions()['service'] ?? null) === $process->name()
            && ($domain->runtimeOptions()['restart'] ?? null) === 'on-failure'
            ? 'unexpected' : ($process->autoRestart() ? 'true' : 'false');
        $template = Template::render('supervisor/conf.d/process.conf', [
            'program' => $programName,
            'command' => str_replace('%', '%%', $process->command()),
            'directory' => str_replace('%', '%%', $directory),
            'user' => $process->user(),
            'count' => $process->numProcs(),
            'start' => $process->autoStart() ? 'true' : 'false',
            'restart' => $restart,
            'timeout' => $process->stopTimeout(),
            'log' => $logDir.'/'.$process->name(),
            'home' => $domain->userHome(),
        ]);

        $writeCommand = new WriteFileCommand();
        $writeCommand->setFile(self::CONF_DIR.'/'.$programName.'.conf');
        $writeCommand->setContent($template);
        $this->commandExecutor->execute($writeCommand, 10);
    }

    private function deleteFile(Domain $domain, string $processName): void
    {
        $deleteCommand = new DeleteFileCommand();
        $deleteCommand->setFile(self::CONF_DIR.'/'.$this->program($domain, $processName).'.conf');

        $this->commandExecutor->execute($deleteCommand, 10);
    }

    public function control(Domain $domain, string $processName, string $action): void
    {
        if (!in_array($action, ['start', 'stop', 'restart', 'status'], true)) {
            throw new \InvalidArgumentException('Invalid supervisor action');
        }

        $programName = $this->program($domain, $processName);

        $command = new Command();
        $command->setName('SupervisorControl');
        $command->setCommand(sprintf(
            '/usr/bin/sudo /usr/bin/supervisorctl %s %s',
            escapeshellarg($action),
            escapeshellarg($programName.':*')
        ));
        $this->commandExecutor->execute($command, 30);
    }

    public function status(Domain $domain, string $processName): ?array
    {
        $programName = $this->program($domain, $processName);

        $command = new Command();
        $command->setName('SupervisorStatus');
        $command->setCommand(sprintf(
            '/usr/bin/sudo /usr/bin/supervisorctl status %s 2>&1',
            escapeshellarg($programName.':*')
        ));

        try {
            $this->commandExecutor->execute($command, 15);
        } catch (\RuntimeException $error) {
            // supervisorctl, durmuş bir süreç için de sıfırdan farklı kod döndürür.
            if (!$command->output()) {
                return null;
            }
        }

        $output = $command->output() ?? '';
        $states = [];
        $stateRegex = '/^\S+\s+(RUNNING|STOPPED|FATAL|STARTING|STOPPING|BACKOFF|EXITED|UNKNOWN)\b/';

        foreach (preg_split('/\r?\n/', $output) as $line) {
            if (preg_match($stateRegex, $line, $m)) {
                $states[] = $m[1];
            }
        }

        if (empty($states)) {
            return null;
        }

        return [
            'program' => $programName,
            'states' => $states,
            'state' => count(array_unique($states)) === 1 ? strtolower($states[0]) : 'partial',
        ];
    }

    public function log(Domain $domain, string $processName, int $lines = 100, bool $isErrorLog = false): string
    {
        $this->program($domain, $processName);
        $logFile = sprintf(
            '%s/logs/supervisor/%s%s.log',
            $domain->userHome(),
            $processName,
            $isErrorLog ? '_error' : ''
        );

        $command = new TailCommand();
        $command->setFile($logFile);
        $command->setNumberOfLines(min(2000, max(10, $lines)));

        try {
            $this->commandExecutor->execute($command, 15);

            return $command->output() ?? '';
        } catch (\Exception $e) {
            return '';
        }
    }

    private function program(Domain $domain, string $processName): string
    {
        if (!preg_match(self::NAME, $processName)) {
            throw new \InvalidArgumentException('Geçersiz program adı.');
        }

        return 'panelix-'.$domain->getDomainName().'-'.$processName;
    }

    private function reload(): void
    {
        $command = new Command();
        $command->setName('SupervisorUpdate');
        $command->setCommand('/usr/bin/sudo -n /usr/bin/supervisorctl reread && /usr/bin/sudo -n /usr/bin/supervisorctl update');
        $this->commandExecutor->execute($command, 30);
    }
}
