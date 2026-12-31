<?php

declare(strict_types=1);

namespace App\Module\Deploy\Git;

use App\Module\Deploy\Entity\DeploySettings;
use App\Module\Deploy\Entity\Deployment;
use App\Module\Deploy\GitHub\GitHubApiClient;
use App\Module\Deploy\GitLab\GitLabApiClient;
use App\Module\Panel\Service\Notifier;
use App\Module\Site\Entity\Domain;
use App\Module\Site\Service\RuntimeConfig;
use App\Module\Supervisor\Entity\SupervisorProcess;
use App\Module\Supervisor\Service\Programs;
use App\Module\WebServer\Nginx\Vhosts;
use App\Shared\System\CommandExecutor;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Deployment akışı: clone -> build -> release symlink -> cleanup.
 * Git deposundan uygulama dağıtımını yönetir.
 */
class Deployer
{
    public function __construct(
        private readonly CommandExecutor $commandExecutor,
        private readonly LoggerInterface $logger,
        private readonly EntityManagerInterface $entityManager,
        private readonly GitHubApiClient $gitHubClient,
        private readonly GitLabApiClient $gitLabClient,
        private readonly Notifier $notifier,
        private readonly Programs $programs,
        private readonly ?Vhosts $vhosts = null,
    ) {
    }

    public function latestCommit(DeploySettings $settings): string
    {
        if (!$settings->usePanelCredentials()) {
            throw new \DomainException('Panel bağlantısı gerekli.');
        }

        $url = $settings->repositoryUrl();
        $branch = $settings->branch() ?? 'main';
        $commit = $settings->provider() === DeploySettings::PROVIDER_GITLAB
            ? ($this->gitLabClient->commits($url, $branch, 1)[0] ?? null)
            : $this->gitHubClient->latestCommit($url, $branch);
        $hash = $commit['sha'] ?? $commit['id'] ?? null;
        if (!is_string($hash) || $hash === '') {
            throw new \RuntimeException('Commit okunamadı.');
        }

        return $hash;
    }

    public function latestRelease(DeploySettings $settings): string
    {
        if (!$settings->usePanelCredentials()) {
            throw new \DomainException('Panel bağlantısı gerekli.');
        }

        $url = $settings->repositoryUrl();
        $release = $settings->provider() === DeploySettings::PROVIDER_GITLAB
            ? ($this->gitLabClient->releases($url, 1)[0] ?? null)
            : $this->gitHubClient->latestRelease($url);
        $tag = $release['tag_name'] ?? $release['tagName'] ?? null;
        if (!is_string($tag) || $tag === '') {
            throw new \RuntimeException('Sürüm etiketi okunamadı.');
        }

        return $tag;
    }

    /**
     * Yeni bir deployment başlatır ve senkron çalıştırır.
     */
    public function deploy(Domain $domain, string $trigger = 'manual', ?string $commitHash = null, ?string $releaseTag = null): Deployment
    {
        $deploySettings = $domain->deploySettings();

        if ($deploySettings === null || !$deploySettings->repositoryUrl()) {
            throw new \RuntimeException('Deploy settings are not configured for this domain');
        }

        self::documentRoot($domain);
        if (($commitHash !== null && $releaseTag !== null)
            || ($commitHash !== null && !preg_match('/^[0-9a-f]{7,64}$/iD', $commitHash))
            || ($releaseTag !== null && (!preg_match('~^[a-zA-Z0-9_][a-zA-Z0-9_./-]{0,63}$~D', $releaseTag) || str_contains($releaseTag, '..')))) {
            throw new \InvalidArgumentException('Geçersiz yayın sürümü.');
        }

        $deployment = new Deployment();
        $deployment->setDomain($domain);
        $deployment->setTrigger($trigger);
        $deployment->setStatus(Deployment::STATUS_CLONING);
        $deployment->setCommitHash($commitHash);
        $deployment->setReleaseTag($releaseTag);
        $deployment->setRelease(date('YmdHis').'-'.bin2hex(random_bytes(4)));
        $this->entityManager->persist($deployment);
        $this->entityManager->flush();

        $start = time();

        try {
            $repositoryDir = sprintf('%s/deploy/repository', $domain->userHome());
            $releasesDir = sprintf('%s/deploy/releases', $domain->userHome());
            $releaseDir = sprintf('%s/%s', $releasesDir, $deployment->release());

            $deployment->setStatus(Deployment::STATUS_DEPLOYING);
            $this->entityManager->flush();
            if ($deploySettings->usePanelCredentials()) {
                $client = $deploySettings->provider() === DeploySettings::PROVIDER_GITHUB ? $this->gitHubClient : $this->gitLabClient;
                PrivateCheckout::export($deploySettings, $deployment, (string) $client->token(), $domain->user(), $releaseDir);
            } else {
                $this->cloneRepository($domain, $deploySettings, $repositoryDir, $deployment);
                $ref = $deployment->revision();
                if ($ref !== null) {
                    $this->runGit($domain, $repositoryDir, ['checkout', '--detach', escapeshellarg($ref)], $deployment);
                }
                $log = new GitCommand();
                $log->setRunAsUser($domain->user());
                $log->setWorkingDirectory($repositoryDir);
                $log->args(['log', '-1', escapeshellarg('--pretty=format:%H|%s')]);
                $this->commandExecutor->execute($log, 15);
                [$hash, $message] = array_pad(explode('|', (string) $log->output(), 2), 2, '');
                $deployment->setCommitHash($hash);
                $deployment->setCommitMessage(mb_substr($message, 0, 255));
                // Keep credentials, hooks and repository history outside the public release.
                $stage = new \App\Shared\System\Command();
                $stage->setName('ExportRelease');
                $sudo = '/usr/bin/sudo -n -u '.escapeshellarg($domain->user()).' -- ';
                $stage->setCommand(sprintf(
                    '%1$s/bin/mkdir -p %2$s && %1$s/bin/mkdir %3$s && %1$s/usr/bin/git -C %4$s archive --format=tar HEAD | %1$s/bin/tar -xf - -C %3$s',
                    $sudo, escapeshellarg($releasesDir), escapeshellarg($releaseDir), escapeshellarg($repositoryDir)
                ));
                $this->commandExecutor->execute($stage, 120);
            }

            // 4. Build komutu
            $build = $deploySettings->buildCommand();
            $runtime = $domain->runtimeOptions() ? RuntimeConfig::values($domain, []) : [];
            if ($domain->type() === Domain::TYPE_GO) {
                if (!$build) {
                    $build = $runtime
                        ? 'CGO_ENABLED='.$runtime['cgo'].' /usr/bin/go build -o '.escapeshellarg($runtime['binary']).' '.escapeshellarg($runtime['package'])
                        : '/usr/bin/go build -o panelix-app .';
                }
                $version = $runtime['version'] ?? \App\Module\Panel\Service\RuntimeVersion::defaults($this->entityManager)['go'];
                $compiler = '/opt/panelix/runtimes/go'.$version.'/bin/go';
                if (preg_match('/^1\.\d+$/D', $version) && is_executable($compiler)) {
                    $build = str_replace('/usr/bin/go ', $compiler.' ', $build);
                }
            } elseif ($runtime && $domain->type() === Domain::TYPE_PYTHON) {
                $venv = escapeshellarg('./'.$runtime['venv']);
                $python = '/opt/panelix/runtimes/bin/python'.$runtime['version'];
                $build = escapeshellarg(is_executable($python) ? $python : '/usr/bin/python'.$runtime['version']).' -m venv '.$venv."\n"
                    .$venv.'/bin/python -m pip install -r '.escapeshellarg('./'.$runtime['requirements'])."\n".$build;
            } elseif ($runtime && $domain->type() === Domain::TYPE_NODEJS) {
                $node = '/opt/panelix/runtimes/node-'.$runtime['version'].'/bin';
                $build = (is_executable($node.'/node') ? 'export PATH='.escapeshellarg($node).':"$PATH"'."\n" : '').'test "$(node -p \'process.versions.node.split(".")[0]\')" = '.escapeshellarg($runtime['version'])."\n"
                    .$runtime['manager'].' install'."\n".$build;
            }
            if ($build) {
                $deployment->setStatus(Deployment::STATUS_BUILDING);
                $this->entityManager->flush();

                try {
                    $script = <<<'PHP'
                        $payload = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
                        if (!chdir($argv[1])) exit(1);
                        foreach (preg_split('/\R/', $payload['env'] ?? '') as $line) {
                            if (trim($line) === '' || str_starts_with(trim($line), '#')) continue;
                            if (!preg_match('/^([A-Za-z_][A-Za-z0-9_]*)=(.*)$/D', $line, $match)) exit(1);
                            putenv($line);
                        }
                        passthru('/bin/bash -eo pipefail -c '.escapeshellarg($payload['build']), $result);
                        exit($result);
                        PHP;
                    $process = new \Symfony\Component\Process\Process([
                        '/usr/bin/sudo', '-n', '-H', '-u', $domain->user(), '--', '/usr/bin/php', '-r', $script, '--', $releaseDir,
                    ], null, null, json_encode(['build' => $build, 'env' => $deploySettings->envVars()], JSON_THROW_ON_ERROR), 600);
                    $process->disableOutput();
                    if ($process->run() !== 0) {
                        throw new \RuntimeException('Derleme başarısız oldu.');
                    }
                    $deployment->appendLog('Derleme tamamlandı.');
                } catch (\Exception $e) {
                    $deployment->appendLog('Derleme başarısız oldu.');
                    throw $e;
                }
            }

            // 5. current symlink
            $this->activateRelease($domain, $deployment);

            // 6. Eski release'leri temizle
            $this->cleanupReleases($domain, $deploySettings);

            $deployment->setStatus(Deployment::STATUS_SUCCESSFUL);
            $deployment->setDuration(time() - $start);
            \App\Module\Panel\Service\Notifications::publish($this->entityManager->getConnection(), 'DEPLOY_RESULT',
                ['domainName' => $domain->getDomainName()], 'succeeded');
            $this->entityManager->flush();

            return $deployment;
        } catch (\Exception $exception) {
            $deployment->setStatus(Deployment::STATUS_FAILED);
            $deployment->setDuration(time() - $start);
            \App\Module\Panel\Service\Notifications::publish($this->entityManager->getConnection(), 'DEPLOY_RESULT',
                ['domainName' => $domain->getDomainName()], 'failed');
            $deployment->appendLog('Yayın tamamlanamadı.');
            $this->entityManager->flush();

            $this->notifier->notify(
                sprintf('Deploy failed: %s', $domain->getDomainName()),
                sprintf("Trigger: %s%s\nError: %s", $trigger, $commitHash !== null ? ' @ ' . $commitHash : '', 'Yayın tamamlanamadı.'),
                'error'
            );

            throw $exception;
        }
    }

    /**
     * Son başarılı release'e geri döner.
     */
    public function rollback(Domain $domain): Deployment
    {
        $lastSuccessful = $this->entityManager
            ->getRepository(Deployment::class)
            ->findOneBy(['domain' => $domain, 'status' => Deployment::STATUS_SUCCESSFUL], ['createdAt' => 'DESC']);

        if ($lastSuccessful === null) {
            throw new \RuntimeException('No successful deployment found to roll back to');
        }

        $deployment = new Deployment();
        $deployment->setDomain($domain);
        $deployment->setTrigger('rollback');
        $deployment->setStatus(Deployment::STATUS_ROLLING_BACK);
        $deployment->setCommitHash($lastSuccessful->commitHash());
        $deployment->setRelease($lastSuccessful->release());
        $this->entityManager->persist($deployment);
        $this->entityManager->flush();

        try {
            $this->activateRelease($domain, $deployment);

            $deployment->setStatus(Deployment::STATUS_SUCCESSFUL);
            $this->entityManager->flush();

            return $deployment;
        } catch (\Exception $e) {
            $deployment->setStatus(Deployment::STATUS_FAILED);
            $deployment->appendLog('Önceki sürüm etkinleştirilemedi.');
            $this->entityManager->flush();

            throw $e;
        }
    }

    public static function documentRoot(Domain $domain): string
    {
        $root = $domain->root() ?? '';
        if (!preg_match('/^[a-z_][a-z0-9_-]{0,31}$/D', (string) $domain->user()) || $domain->user() === 'root'
            || str_contains($root, '..') || str_contains($root, '\\') || str_contains($root, "\0")
            || ($root !== '/' && str_starts_with($root, '/'))) {
            throw new \InvalidArgumentException('Geçersiz site veya yayın dizini.');
        }

        // The site's default document root is htdocs itself. realpath drops trailing slashes.
        return rtrim($domain->userHome().'/htdocs/'.$root, '/');
    }

    private function activateRelease(Domain $domain, Deployment $deployment): void
    {
        $releasesDir = sprintf('%s/deploy/releases', $domain->userHome());
        $releaseDir = sprintf('%s/%s', $releasesDir, $deployment->release());
        $currentLink = sprintf('%s/deploy/current', $domain->userHome());

        // root docroot'u deploy/current'a yönlendir
        $docroot = self::documentRoot($domain);

        $script = <<<'PHP'
            [, $release, $current, $docroot] = $argv;
            if (realpath($release) !== $release || !is_dir($release) || realpath($docroot) !== $docroot) exit(1);
            $public = $docroot.'/current';
            if ((file_exists($public) && !is_link($public)) || (file_exists($current) && !is_link($current))) exit(1);
            foreach ([$public => $current, $current => $release] as $link => $target) {
                $temporary = $link.'.'.bin2hex(random_bytes(8));
                if (!symlink($target, $temporary) || !rename($temporary, $link)) exit(1);
            }
            PHP;
        $this->siteCommand($domain, $script, [$releaseDir, $currentLink, $docroot]);
        if ($domain->type() === Domain::TYPE_GO || ($domain->runtimeOptions()
            && in_array($domain->type(), [Domain::TYPE_PYTHON, Domain::TYPE_NODEJS], true))) {
            $this->startApplication($domain);
        }
        $deployment->appendLog(sprintf('Release %s activated', $deployment->release()));
    }

    private function startApplication(Domain $domain): void
    {
        $options = RuntimeConfig::values($domain, []);
        $port = $options['port'];
        if (!$port || $port < 1024 || $port > 65535
            || ($domain->type() === Domain::TYPE_GO && ($port < 20000 || $port > 29999))) {
            throw new \RuntimeException('Site portu geçersiz.');
        }
        $name = $options['service'] ?? 'panelix-'.$domain->type();
        $process = $this->entityManager->getRepository(SupervisorProcess::class)->findOneBy(['domain' => $domain, 'name' => $name]);
        $new = !$process;
        $process ??= new SupervisorProcess();
        $process->setName($name);
        $process->setDomain($domain);
        $process->setUserName($domain->user());
        $process->setWorkingDirectory($domain->userHome().'/deploy/current');
        $process->setCommand(RuntimeConfig::command($domain->type(), $options));
        $process->setAutoRestart(($options['restart'] ?? 'always') !== 'no');
        $this->programs->write($domain, $process);
        if (!$new) {
            $this->programs->control($domain, $name, 'restart');
        }
        for ($i = 0; $i < 10; ++$i) {
            usleep(250000);
            $status = $this->programs->status($domain, $name);
            if (in_array('RUNNING', $status['states'] ?? [], true)) {
                $socket = @stream_socket_client('tcp://127.0.0.1:'.$port, $errno, $message, 1);
                if ($socket) {
                    fclose($socket);
                    $this->entityManager->persist($process);
                    if (isset($options['activePort'])) {
                        if (!$this->vhosts) {
                            throw new \RuntimeException('NGINX güncellenemedi.');
                        }
                        $runtime = $domain->runtimeOptions();
                        unset($runtime['activePort']);
                        $domain->setRuntimeOptions($runtime);
                        try {
                            $this->vhosts->update($domain, null, fn () => $this->entityManager->flush());
                        } catch (\Throwable $e) {
                            $domain->setRuntimeOptions($options);
                            throw $e;
                        }
                    }
                    return;
                }
            }
        }
        if ($new) {
            $this->programs->remove($domain, $name);
        }
        throw new \RuntimeException('Uygulama dinlemeye başlamadı.');
    }

    private function siteCommand(Domain $domain, string $script, array $args): void
    {
        $process = new \Symfony\Component\Process\Process([
            '/usr/bin/sudo', '-n', '-u', $domain->user(), '--', '/usr/bin/php', '-r', $script, '--', ...$args,
        ]);
        if ($process->run() !== 0) {
            throw new \RuntimeException('Yayın dizini işlenemedi.');
        }
    }

    private function cleanupReleases(Domain $domain, DeploySettings $deploySettings): void
    {
        $script = <<<'PHP'
            [, $dir, $keep] = $argv;
            if (realpath($dir) !== $dir) exit(1);
            $active = realpath(dirname($dir).'/current');
            $names = array_filter(scandir($dir), static fn ($name) => preg_match('/^\d{14}(?:-[a-f0-9]{8})?$/D', $name));
            foreach (array_slice($names, 0, max(0, count($names) - (int) $keep)) as $name) {
                $path = $dir.'/'.$name;
                if ($active === $path || is_link($path)) continue;
                passthru('/bin/rm -rf -- '.escapeshellarg($path), $status);
                if ($status !== 0) exit(1);
            }
            PHP;
        try {
            $this->siteCommand($domain, $script, [$domain->userHome().'/deploy/releases', (string) max(2, $deploySettings->keepReleases())]);
        } catch (\Throwable) {
            $this->logger->error('Eski yayınlar temizlenemedi.');
        }
    }

    private function cloneRepository(Domain $domain, DeploySettings $deploySettings, string $repositoryDir, Deployment $deployment): void
    {
        $url = $deploySettings->repositoryUrl();

        $branch = $deploySettings->branch() ?: 'main';

        $exists = new \Symfony\Component\Process\Process([
            '/usr/bin/sudo', '-n', '-u', $domain->user(), '--', '/usr/bin/test', '-d', $repositoryDir.'/.git',
        ]);
        if ($exists->run() === 0) {
            $this->runGit($domain, $repositoryDir, ['remote', 'set-url', 'origin', escapeshellarg($url)], $deployment);
            $this->runGit($domain, $repositoryDir, ['fetch', '--prune', '--tags', 'origin', escapeshellarg('+refs/heads/'.$branch.':refs/remotes/origin/'.$branch)], $deployment);
            $this->runGit($domain, $repositoryDir, ['reset', '--hard', 'origin/' . escapeshellarg($branch)], $deployment);
        } else {
            $deployDir = sprintf('%s/deploy', $domain->userHome());

            $mkdirCommand = new \App\Shared\System\Command();
            $mkdirCommand->setName('CreateDeployDirectory');
            $mkdirCommand->setCommand('/usr/bin/sudo -n -u '.escapeshellarg($domain->user()).' -- /bin/mkdir -p '.escapeshellarg($deployDir));
            $this->commandExecutor->execute($mkdirCommand, 10);

            $this->runGit($domain, $deployDir, ['clone', escapeshellarg($url), '-b', escapeshellarg($branch), escapeshellarg($repositoryDir)], $deployment);
        }

    }

    private function runGit(Domain $domain, string $workingDirectory, array $args, Deployment $deployment): void
    {
        $command = new GitCommand();
        $command->setRunAsUser($domain->user());
        $command->setWorkingDirectory($workingDirectory);
        $command->args($args);

        try {
            $this->commandExecutor->execute($command, 300);
            if ($command->output()) {
                $deployment->appendLog(preg_replace('~https?://[^/\s]+@~', 'https://', $command->output()));
            }
        } catch (\Exception $e) {
            $deployment->appendLog('Git işlemi başarısız oldu.');

            throw $e;
        }
    }
}
