<?php

declare(strict_types=1);

namespace App\Module\Backup\Service;

use App\Module\CronJob\Service\Crontab;
use App\Module\Database\Entity\Database;
use App\Module\Database\Entity\DatabaseServer;
use App\Module\Panel\Service\EventQueue;
use App\Module\Site\Entity\Domain;
use App\Module\WebServer\Command\NginxConfigTestCommand;
use App\Shared\System\Command;
use App\Shared\System\Command\CreateDirectoryCommand;
use App\Shared\System\Command\DeleteFileCommand;
use App\Shared\System\Command\ServiceReloadCommand;
use App\Shared\System\Command\TarCreateCommand;
use App\Shared\System\CommandExecutor;
use Symfony\Component\Process\Process;

/**
 * Backup/Restore — site dosyaları + veritabanı + vhost config.
 * Yedek dizini: /opt/panelix/backups/sites
 *
 * Arşiv yapısı (restore akışı bu yapıya dayanır):
 *   manifest.json               — domain bilgileri + DB listesi
 *   files.tar.gz                — domain home tar'ı
 *   databases/<name>.sql        — DB dump'ları
 *   config/vhost.conf           — nginx vhost
 *   config/pool.conf            — php-fpm pool
 *   config/cron                 — /etc/cron.d/panelix-site-<uuid>
 */
class Archiver
{
    public const BACKUP_DIRECTORY = '/opt/panelix/backups/sites';

    public function __construct(
        private readonly CommandExecutor $commandExecutor,
        private readonly Crontab $crontab,
    ) {
    }

    /**
     * Domain yedeği: files + databases + vhost config.
     *
     * @return string backup file path
     */
    public function create(Domain $domain): string
    {
        $cron = $this->crontab->path($domain);
        $timestamp = date('Y-m-d_H-i-s');
        $targetFile = self::BACKUP_DIRECTORY.'/'.ArchiveName::prefix($domain).$timestamp.'.tar.gz';

        $this->createBackupDirectory();
        if (in_array(basename($targetFile), array_column($this->list(), 'file'), true)) {
            throw new \RuntimeException('Bu saniye için bir yedek zaten var.');
        }

        // Geçici çalışma dizini
        $workDir = sprintf('/tmp/panelix-backup-%s', bin2hex(random_bytes(16)));
        $this->mkdir($workDir);

        try {
            // 1. Site dosyaları (domain home)
            $filesArchive = sprintf('%s/files.tar.gz', $workDir);
            $tarCommand = new TarCreateCommand();
            $tarCommand->setSourceFile($domain->userHome());
            $tarCommand->setTargetFile($filesArchive);
            $this->commandExecutor->execute($tarCommand, 1800);

            // 2. Veritabanı dump'ları
            $dumpFiles = $this->dumpDatabases($domain, $workDir);

            // 3. vhost + pool + cron config
            $configDir = sprintf('%s/config', $workDir);
            $this->mkdir($configDir);

            $this->copyIfExists(sprintf('/etc/nginx/sites-enabled/%s.conf', $domain->getDomainName()), $configDir . '/vhost.conf');
            $this->copyIfExists(
                sprintf('/etc/php/%s/fpm/pool.d/%s.conf', $domain->phpSettings()?->phpVersion() ?? PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION, $domain->getDomainName()),
                $configDir . '/pool.conf'
            );
            $this->copyIfExists($cron, $configDir . '/cron');

            // 4. Manifest
            $manifest = [
                'domainUuid' => $domain->uuid(),
                'accountUuid' => $domain->account()?->uuid(),
                'domainName' => $domain->getDomainName(),
                'account' => $domain->account()?->name(),
                'siteUser' => $domain->user(),
                'userHome' => $domain->userHome(),
                'type' => $domain->type(),
                'phpVersion' => $domain->phpSettings()?->phpVersion(),
                'poolPort' => $domain->phpSettings()?->poolPort(),
                'databases' => $dumpFiles,
                'createdAt' => date('c'),
            ];
            $this->writeFile(sprintf('%s/manifest.json', $workDir), json_encode($manifest, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));

            // 5. Hepsini tek arşivde birleştir (backup-root içerikleri)
            $staged = $targetFile.'.'.bin2hex(random_bytes(8)).'.part';
            $this->tarDirectory($workDir, $staged);
            (new Process(['/usr/bin/sudo', '-n', '/bin/chmod', '600', $staged]))->mustRun();
            (new Process(['/usr/bin/sudo', '-n', '/bin/mv', '-T', '--', $staged, $targetFile]))->mustRun();
        } finally {
            $this->cleanupDirectory($workDir);
        }

        EventQueue::addEvent(EventQueue::EVENT_BACKUP_CREATE, null, ['domainName' => $domain->getDomainName(), 'file' => basename($targetFile)]);

        return $targetFile;
    }

    /**
     * Domain yedeğini geri yükler:
     * manifest doğrula → dosyaları geri yükle → DB dump'ları import et →
     * vhost/pool/cron config'lerini geri yaz → nginx + fpm reload.
     */
    public function restore(Domain $domain, string $backupFile): void
    {
        $this->restoreSelection($domain, $backupFile, 'all');
    }

    public function restoreSelection(Domain $domain, string $backupFile, string $part, ?string $databaseName = null): void
    {
        if (!in_array($part, ['files','database','all'], true) || ($part === 'database' && !$databaseName)) {
            throw new \InvalidArgumentException('Geçersiz geri yükleme kapsamı.');
        }
        $this->verify($backupFile);
        if (!str_starts_with($backupFile, $domain->getDomainName().'_') || !$domain->user() || $domain->user() === 'root') {
            throw new \InvalidArgumentException('Yedek bu siteye ait değil.');
        }
        $path = self::BACKUP_DIRECTORY.'/'.$backupFile;

        $workDir = sprintf('/tmp/panelix-restore-%s', bin2hex(random_bytes(16)));
        $this->mkdir($workDir);

        try {
            $extract = new Process(['/bin/tar', '--no-same-owner', '--no-same-permissions', '--no-overwrite-dir', '-xzf', '-', '-C', $workDir]);
            $this->pipe($path, $extract);
            $entries = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($workDir,
                \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::SELF_FIRST);
            foreach ($entries as $entry) {
                if ($entry->isLink() || (!$entry->isDir() && !$entry->isFile())) {
                    throw new \InvalidArgumentException('Yedek içeriği geçersiz.');
                }
            }
            $manifest = json_decode(file_get_contents($workDir.'/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
            $home = $domain->userHome();
            if (!is_array($manifest) || ($manifest['domainUuid'] ?? null) !== $domain->uuid()
                || !array_key_exists('accountUuid', $manifest) || $manifest['accountUuid'] !== $domain->account()?->uuid()
                || ($manifest['domainName'] ?? null) !== $domain->getDomainName() || ($manifest['userHome'] ?? null) !== $home
                || ($manifest['siteUser'] ?? null) !== $domain->user() || ($manifest['type'] ?? null) !== $domain->type()
                || !function_exists('posix_getpwnam') || (posix_getpwnam($domain->user())['dir'] ?? null) !== $home
                || realpath($home) !== $home || !is_file($workDir.'/files.tar.gz')) {
                throw new \InvalidArgumentException('Yedek bildirimi siteyle eşleşmiyor.');
            }
            $databases = $part === 'files' ? [] : $this->databases($domain, $manifest, $workDir.'/databases');
            $cron = $workDir.'/config/cron';
            $restoreCron = $part === 'all' && is_file($cron) ? $this->crontab->prepareRestore($domain, $cron) : null;

            if ($part !== 'database') {
                $stream = fopen($workDir.'/files.tar.gz', 'rb');
                try {
                    (new Process(['/usr/bin/sudo', '-n', '-u', $domain->user(), '--', '/bin/tar', '--no-same-owner',
                        '--no-overwrite-dir', '--exclude=./logs/nginx', '--exclude=./logs/supervisor', '-xzf', '-', '-C', $home], null, null, $stream, 1800))->mustRun();
                } finally {
                    fclose($stream);
                }
            }
            if ($part === 'database') {
                $databases = array_filter($databases, static fn ($db) => $db->name() === $databaseName);
                if (count($databases) !== 1) {
                    throw new \DomainException('Veritabanı bu site yedeğinde bulunamadı.');
                }
            }
            foreach ($databases as $database) {
                $name = $database->name();
                $this->databaseTransfer($database->server(), $name, $workDir.'/databases/'.$name.'.sql', true);
            }

            if ($part === 'all') {
                // 4. Config'leri geri yaz
                $this->restoreConfigFile($workDir, 'vhost.conf', sprintf('/etc/nginx/sites-enabled/%s.conf', $domain->getDomainName()));
                $this->restoreConfigFile($workDir, 'pool.conf', sprintf(
                    '/etc/php/%s/fpm/pool.d/%s.conf',
                    $domain->phpSettings()?->phpVersion() ?? PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION,
                    $domain->getDomainName()
                ));
                if ($restoreCron !== null) {
                    $restoreCron();
                }

                // 5. Servisleri yenile
                $this->commandExecutor->execute(new NginxConfigTestCommand(), 30);
                (new Process(['/usr/bin/sudo', '-n', '/usr/sbin/nginx', '-s', 'reload']))->mustRun();

                $phpVersion = $domain->phpSettings()?->phpVersion();

                if ($phpVersion !== null) {
                    $reloadFpm = new ServiceReloadCommand();
                    $reloadFpm->setService(sprintf('php%s-fpm', $phpVersion));

                    $this->commandExecutor->execute($reloadFpm, 30);
                }
            }
        } finally {
            $this->cleanupDirectory($workDir);
        }

        EventQueue::addEvent(EventQueue::EVENT_BACKUP_RESTORE, null, ['domainName' => $domain->getDomainName(), 'file' => basename($backupFile), 'part' => $part, 'database' => $databaseName]);
    }

    public function list(): array
    {
        $script = <<<'PHP'
            $rows = [];
            foreach (glob($argv[1].'/*.tar.gz') ?: [] as $file) {
                if (is_file($file) && !is_link($file) && preg_match('/^[a-zA-Z0-9_.-]+\.tar\.gz$/D', basename($file))) {
                    $rows[] = ['file' => basename($file), 'size' => filesize($file)];
                }
            }
            echo json_encode($rows, JSON_THROW_ON_ERROR);
            PHP;
        $result = json_decode((new Process(['/usr/bin/sudo', '-n', '/usr/bin/php', '-r', $script, '--', self::BACKUP_DIRECTORY]))
            ->mustRun()->getOutput(), true, 512, JSON_THROW_ON_ERROR);
        foreach ($result as &$entry) {
            $entry['createdAt'] = ArchiveName::timestamp($entry['file']);
        }
        unset($entry);

        usort($result, function ($a, $b) {
            return strcmp($b['file'], $a['file']);
        });

        return $result;
    }

    public function verify(string $file): void
    {
        if (basename($file) !== $file || !str_ends_with($file, '.tar.gz') || !in_array($file, array_column($this->list(), 'file'), true)) {
            throw new \InvalidArgumentException('Geçersiz yedek.');
        }
        $process = new Process([
            '/usr/bin/sudo', '-n', '/bin/tar', '-tzf', self::BACKUP_DIRECTORY.'/'.$file,
        ]);
        $process->setTimeout(300);
        $process->mustRun();
        $entries = explode("\n", trim($process->getOutput()));
        if (!in_array('./manifest.json', $entries, true) || !in_array('./files.tar.gz', $entries, true)) {
            throw new \RuntimeException('Arşiv eksik.');
        }
        foreach ($entries as $entry) {
            if (!preg_match('~^\./(?:manifest\.json|files\.tar\.gz|config/(?:vhost\.conf|pool\.conf|cron)?|databases/(?:[a-zA-Z0-9_-]+\.sql)?)?$~D', $entry)) {
                throw new \RuntimeException('Geçersiz arşiv girdisi.');
            }
        }
    }

    public function stream(string $file): void
    {
        $this->verify($file);
        $process = new Process(['/usr/bin/sudo', '-n', '/bin/cat', '--', self::BACKUP_DIRECTORY.'/'.$file]);
        $process->setTimeout(1800);
        $process->disableOutput();
        $process->mustRun(static function (string $type, string $chunk): void {
            if ($type === Process::OUT) {
                echo $chunk;
            }
        });
    }

    private function pipe(string $path, Process $extract): void
    {
        $source = new Process(['/usr/bin/sudo', '-n', '/bin/cat', '--', $path]);
        $source->setTimeout(1800);
        $source->start();
        $extract->setInput($source->getIterator(Process::ITER_SKIP_ERR));
        $extract->setTimeout(1800);
        $extract->mustRun();
        if ($source->wait() !== 0) {
            throw new \RuntimeException('Arşiv okunamadı.');
        }
    }

    public function delete(string $backupFile): void
    {
        if (!in_array($backupFile, array_column($this->list(), 'file'), true)) {
            throw new \InvalidArgumentException('Geçersiz yedek.');
        }
        $path = self::BACKUP_DIRECTORY.'/'.$backupFile;

        $deleteCommand = new DeleteFileCommand();
        $deleteCommand->setFile($path);

        try {
            $this->commandExecutor->execute($deleteCommand, 10);
        } catch (\Exception $e) {
            throw new \RuntimeException('Backup not found: ' . basename($backupFile));
        }

        EventQueue::addEvent(EventQueue::EVENT_BACKUP_DELETE, null, ['file' => basename($backupFile)]);
    }

    /** @return list<Database> */
    private function databases(Domain $domain, array $manifest, string $directory): array
    {
        $entries = $manifest['databases'] ?? null;
        $files = glob($directory.'/*.sql');
        if (!is_array($entries) || !array_is_list($entries) || $files === false || count($files) !== count($entries)) {
            throw new \InvalidArgumentException('SQL dosyaları yedek bildirimiyle eşleşmiyor.');
        }

        $available = [];
        foreach ($domain->databases() as $database) {
            if ($database->server() !== null) {
                $available[$database->uuid()] = $database;
            }
        }

        $selected = [];
        foreach ($entries as $entry) {
            $uuid = $entry['uuid'] ?? null;
            $name = $entry['name'] ?? null;
            $database = is_string($uuid) ? ($available[$uuid] ?? null) : null;
            if (!$database || !is_string($name) || $database->name() !== $name || isset($selected[$name])
                || !preg_match('/^[a-zA-Z0-9_-]+$/D', $name) || !is_file($directory.'/'.$name.'.sql')) {
                throw new \InvalidArgumentException('Yedekteki veritabanı bu siteyle eşleşmiyor.');
            }
            $selected[$name] = $database;
        }

        return array_values($selected);
    }

    private function dumpDatabases(Domain $domain, string $workDir): array
    {
        $databasesDir = sprintf('%s/databases', $workDir);
        $this->mkdir($databasesDir);

        $dumped = [];

        foreach ($domain->databases() as $database) {
            if ($database->server() === null) {
                throw new \RuntimeException('Yedeklenecek veritabanının sunucusu yok.');
            }
            if (isset($dumped[$database->name()])) {
                throw new \RuntimeException('Aynı isimde birden fazla veritabanı var.');
            }

            $dumpFile = sprintf('%s/%s.sql', $databasesDir, $database->name());

            $this->databaseTransfer($database->server(), $database->name(), $dumpFile, false);
            $dumped[$database->name()] = ['name' => $database->name(), 'uuid' => $database->uuid()];
        }

        return array_values($dumped);
    }

    private function databaseTransfer(DatabaseServer $server, string $name, string $path, bool $restore): void
    {
        if (!preg_match('/^[a-zA-Z0-9_-]+$/D', $name)) {
            throw new \InvalidArgumentException('Geçersiz veritabanı.');
        }
        $address = ['--host='.$server->host(), '--port='.$server->port()];
        if ($server->engine() === DatabaseServer::ENGINE_POSTGRESQL) {
            $args = $restore ? ['/usr/bin/psql', '-v', 'ON_ERROR_STOP=1', '-X'] : ['/usr/bin/pg_dump', '--clean', '--if-exists'];
            $args = [...$args, '--username='.$server->user(), '--no-password', ...$address, '--dbname='.$name];
            $env = ['PGPASSWORD' => $server->plain()];
        } elseif (in_array($server->engine(), [DatabaseServer::ENGINE_MYSQL, DatabaseServer::ENGINE_MARIADB], true)) {
            $args = $restore ? ['/usr/bin/mysql'] : ['/usr/bin/mysqldump', '--single-transaction'];
            $args = [...$args, '--user='.$server->user(), ...$address, '--', $name];
            $env = ['MYSQL_PWD' => $server->plain()];
        } else {
            throw new \RuntimeException('Bu veritabanı motoru için arşivleme desteklenmiyor.');
        }
        $file = fopen($path, $restore ? 'rb' : 'xb');
        try {
            $process = new Process($args, null, $env, $restore ? $file : null, 1800);
            $process->disableOutput();
            $process->mustRun(static function (string $type, string $chunk) use ($file, $restore): void {
                if (!$restore && $type === Process::OUT && fwrite($file, $chunk) !== strlen($chunk)) {
                    throw new \RuntimeException('Veritabanı arşivi yazılamadı.');
                }
            });
        } finally {
            fclose($file);
        }
    }

    private function restoreConfigFile(string $workDir, string $name, string $target): void
    {
        $source = sprintf('%s/config/%s', $workDir, $name);

        $checkCommand = new Command();
        $checkCommand->setName('RestoreConfigCheck');
        $checkCommand->setCommand(sprintf('/usr/bin/sudo /usr/bin/test -f %s', escapeshellarg($source)));

        try {
            $this->commandExecutor->execute($checkCommand, 5);
        } catch (\Exception $e) {
            return; // yedekte yok — config geri yüklenmez
        }

        $copyCommand = new \App\Shared\System\Command\CopyFileCommand();
        $copyCommand->setSourceFile($source);
        $copyCommand->setDestinationFile($target);
        $this->commandExecutor->execute($copyCommand, 30);
    }

    private function createBackupDirectory(): void
    {
        $mkdirCommand = new CreateDirectoryCommand();
        $mkdirCommand->setDirectory(self::BACKUP_DIRECTORY);
        $this->commandExecutor->execute($mkdirCommand, 10);
        (new Process(['/usr/bin/sudo', '-n', '/bin/chmod', '700', self::BACKUP_DIRECTORY]))->mustRun();
    }

    private function mkdir(string $directory): void
    {
        if (!mkdir($directory, 0700)) {
            throw new \RuntimeException('Yedek çalışma dizini oluşturulamadı.');
        }
    }

    /**
     * Çalışma dizinini içerikle birlikte siler (/tmp altındaki geçici dizin).
     */
    private function cleanupDirectory(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }

        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($files as $file) {
            $file->isDir() ? @rmdir($file->getPathname()) : @unlink($file->getPathname());
        }

        @rmdir($directory);
    }

    private function writeFile(string $path, string $content): void
    {
        if (file_put_contents($path, $content) !== strlen($content)) {
            throw new \RuntimeException('Yedek bildirimi kaydedilemedi.');
        }
    }

    private function copyIfExists(string $source, string $destination): void
    {
        $checkCommand = new Command();
        $checkCommand->setName('BackupFileCheck');
        $checkCommand->setCommand(sprintf('/usr/bin/sudo /usr/bin/test -f %s', escapeshellarg($source)));

        try {
            $this->commandExecutor->execute($checkCommand, 5);
        } catch (\Exception $e) {
            return; // dosya yoksa sorun değil
        }

        $copyCommand = new \App\Shared\System\Command\CopyFileCommand();
        $copyCommand->setSourceFile($source);
        $copyCommand->setDestinationFile($destination);
        $this->commandExecutor->execute($copyCommand, 30);
    }

    private function tarDirectory(string $directory, string $targetFile): void
    {
        $command = new Command();
        $command->setName('TarCreateDirectory');
        $command->setCommand(sprintf(
            '/usr/bin/sudo /bin/tar -C %s -czf %s .',
            escapeshellarg($directory),
            escapeshellarg($targetFile)
        ));
        $this->commandExecutor->execute($command, 1800);
    }
}
