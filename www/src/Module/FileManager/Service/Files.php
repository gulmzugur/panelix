<?php

declare(strict_types=1);

namespace App\Module\FileManager\Service;

use App\Module\Site\Entity\Domain;
use App\Shared\System\Command;
use App\Shared\System\Command\ChownCommand;
use App\Shared\System\CommandExecutor;
use Symfony\Component\Process\Process;

class Files
{
    private const LIMIT = 2 * 1024 * 1024;

    public function __construct(private readonly CommandExecutor $executor)
    {
    }

    public function resolve(Domain $domain, string $path): string
    {
        $this->siteUser($domain);
        $home = $domain->userHome();
        if (str_contains($path, "\0")) {
            throw new \InvalidArgumentException('Geçersiz dosya yolu.');
        }

        if (in_array($path, ['', '/', '~', $home], true)) {
            return $home;
        }
        if (str_starts_with($path, '~/')) {
            $path = substr($path, 2);
        } elseif (str_starts_with($path, '/')) {
            if (!str_starts_with($path, $home.'/')) {
                throw new \InvalidArgumentException('Yol site dizininin dışında.');
            }
            $path = substr($path, strlen($home) + 1);
        }

        $parts = [];
        foreach (explode('/', $path) as $part) {
            if ('' === $part || '.' === $part) {
                continue;
            }
            if ('..' === $part) {
                if (!$parts) {
                    throw new \InvalidArgumentException('Yol site dizininin dışında.');
                }
                array_pop($parts);

                continue;
            }
            $parts[] = $part;
        }

        return $parts ? $home.'/'.implode('/', $parts) : $home;
    }

    /**
     * Path'in gerçekten domain home altında olduğundan emin olmak için sunucuda
     * realpath doğrulaması yapar (symlink atlama saldırılarına karşı).
     */
    public function validate(Domain $domain, string $path): void
    {
        $home = $domain->userHome();
        if ($this->resolve($domain, $path) !== $path) {
            throw new \InvalidArgumentException('Yol site dizininin dışında.');
        }

        $command = new Command();
        $command->setName('FileManagerPathCheck');
        $command->setCommand(sprintf(
            '/usr/bin/sudo -n /usr/bin/php -r %s -- %s %s',
            escapeshellarg('$p = realpath($argv[1]); $h = $argv[2]; if ($p === false || $p !== $argv[1] || ($p !== $h && strpos($p, $h . "/") !== 0)) { exit(1); }'),
            escapeshellarg($path),
            escapeshellarg($home)
        ));

        try {
            $this->executor->execute($command, 10);
        } catch (\RuntimeException $error) {
            throw new \InvalidArgumentException('Dosya yolu doğrulanamadı.', previous: $error);
        }
    }

    public function list(Domain $domain, string $directory = '/', bool $all = true): array
    {
        return $this->entries($domain, $directory, $all ? 'all' : 'visible');
    }

    public function stat(Domain $domain, string $path): ?array
    {
        return $this->entries($domain, $path, 'stat')[0] ?? null;
    }

    private function entries(Domain $domain, string $path, string $mode): array
    {
        $path = $this->resolve($domain, $path);
        $home = $domain->userHome();
        $this->validate($domain, $mode === 'stat' && $home !== $path ? dirname($path) : $path);
        $script = <<<'PHP'
            [, $path, $mode] = $argv;
            $dir = $mode === 'stat' ? dirname($path) : $path;
            if (realpath($dir) !== $dir || !is_dir($dir)) exit(1);
            $names = $mode === 'stat' ? [basename($path)] : scandir($dir);
            if ($names === false) exit(1);
            $entries = [];
            foreach ($names as $name) {
                if ($name === '.' || $name === '..' || ($mode === 'visible' && $name[0] === '.')) continue;
                $file = $dir.'/'.$name;
                $info = @lstat($file);
                if (!$info) continue;
                $link = is_link($file);
                $entries[] = [
                    'name' => $name, 'path' => $file, 'isDirectory' => !$link && is_dir($file),
                    'isSymlink' => $link, 'linkTarget' => null, 'isFile' => !$link && is_file($file),
                    'permissions' => sprintf('%04o', $info['mode'] & 0777),
                    'owner' => posix_getpwuid($info['uid'])['name'] ?? (string) $info['uid'],
                    'group' => posix_getgrgid($info['gid'])['name'] ?? (string) $info['gid'],
                    'size' => $info['size'], 'modified' => date('Y-m-d H:i', $info['mtime']),
                ];
            }
            echo json_encode($entries, JSON_THROW_ON_ERROR);
            PHP;
        $process = $this->process($domain, '/usr/bin/php', '-r', $script, '--', $path, $mode);

        return json_decode($process->mustRun()->getOutput(), true, flags: JSON_THROW_ON_ERROR);
    }

    public function stream(Domain $domain, string $path): void
    {
        $resolved = $this->resolve($domain, $path);
        $this->validate($domain, $resolved);
        $process = $this->process($domain, '/bin/cat', '--', $resolved);
        $process->setTimeout(120);
        $process->disableOutput();
        $process->mustRun(static function (string $type, string $chunk): void {
            if ($type === Process::OUT) {
                echo $chunk;
            }
        });
    }

    public function read(Domain $domain, string $path, int $maxBytes = self::LIMIT): string
    {
        $resolved = $this->resolve($domain, $path);
        $this->validate($domain, $resolved);

        $process = $this->process($domain, '/usr/bin/head', '-c', (string) ($maxBytes + 1), '--', $resolved);
        $content = $process->mustRun()->getOutput();
        if (strlen($content) > $maxBytes || str_contains($content, "\0") || !mb_check_encoding($content, 'UTF-8')) {
            throw new \LengthException('Bu dosya metin düzenleyicisinde açılamıyor.');
        }

        return $content;
    }

    public function save(Domain $domain, string $path, string $content, ?string $revision = null): void
    {
        $resolved = $this->resolve($domain, $path);
        $this->validate($domain, $resolved);
        if (strlen($content) > self::LIMIT || str_contains($content, "\0") || !mb_check_encoding($content, 'UTF-8')) {
            throw new \LengthException('Geçersiz metin veya dosya boyutu.');
        }
        $script = <<<'PHP'
            [, $file, $home, $revision, $limit] = $argv;
            if (realpath($file) !== $file || !str_starts_with($file, $home.'/') || !is_file($file)) exit(1);
            $stream = fopen($file, 'r+b');
            if (!$stream || !flock($stream, LOCK_EX) || fstat($stream)['size'] > (int) $limit) exit(1);
            if ($revision !== '' && !hash_equals($revision, hash('sha256', stream_get_contents($stream)))) exit(2);
            $data = stream_get_contents(STDIN);
            if (!rewind($stream) || fwrite($stream, $data) !== strlen($data) || !ftruncate($stream, strlen($data)) || !fflush($stream)) exit(1);
            fclose($stream);
            PHP;
        $process = $this->process($domain, '/usr/bin/php', '-r', $script, '--', $resolved, $domain->userHome(), $revision ?? '', (string) self::LIMIT);
        $process->setInput($content);
        if ($process->run() === 2) {
            throw new \UnexpectedValueException('Dosya değişti. Yeniden açın.');
        }
        if (!$process->isSuccessful()) {
            throw new \RuntimeException('Dosya kaydedilemedi.');
        }
    }

    public function mkdir(Domain $domain, string $path): void
    {
        $this->createEntry($domain, $path, null);
    }

    public function create(Domain $domain, string $path, string|\SplFileInfo $content = ''): void
    {
        $this->createEntry($domain, $path, $content);
    }

    private function process(Domain $domain, string ...$arguments): Process
    {
        return new Process(['/usr/bin/sudo', '-n', '-u', $this->siteUser($domain), '--', ...$arguments]);
    }

    private function siteUser(Domain $domain): string
    {
        $user = $domain->user();
        if (!$user || $user === 'root' || !preg_match('/^[a-z_][a-z0-9_.-]*$/iD', $user)) {
            throw new \InvalidArgumentException('Geçersiz site kullanıcısı.');
        }

        return $user;
    }

    public function extractZip(Domain $domain, string $source, string $folder): void
    {
        $source = $this->resolve($domain, $source);
        if (str_contains($folder, "\0") || in_array($folder, ['', '.', '..'], true) || basename($folder) !== $folder || !str_ends_with(strtolower($source), '.zip')) {
            throw new \InvalidArgumentException('Geçersiz klasör veya arşiv.');
        }
        $this->validate($domain, $source);
        $script = <<<'PHP'
            if (!chdir($argv[1]) || getcwd() !== $argv[1] || is_link($argv[2])) exit(1);
            $zip = new ZipArchive();
            if ($zip->open($argv[2], ZipArchive::RDONLY) !== true) exit(1);
            $total = 0;
            for ($i = 0; $i < $zip->numFiles; ++$i) {
                $entry = $zip->statIndex($i);
                $name = $entry['name'];
                $total += $entry['size'];
                if ($name === '' || $name[0] === '/' || in_array('..', explode('/', $name), true)
                    || $total > disk_free_space('.')) exit(1);
            }
            if (!mkdir($argv[3], 0750)) exit(1);
            exit($zip->extractTo($argv[3]) ? 0 : 1);
            PHP;
        $this->process($domain, '/usr/bin/php', '-r', $script, '--', dirname($source), basename($source), $folder)->mustRun();
    }

    public function zipSelection(Domain $domain, array $paths, string $target): void
    {
        $target = $this->resolve($domain, $target);
        $dir = dirname($target);
        if (!$paths || !str_ends_with(strtolower($target), '.zip')) {
            throw new \InvalidArgumentException('Geçersiz arşiv adı.');
        }
        $names = [];
        foreach ($paths as $path) {
            if (!is_string($path) || '' === $path) {
                throw new \InvalidArgumentException('Geçersiz seçim.');
            }
            $source = $this->resolve($domain, $path);
            if (dirname($source) !== $dir || $source === $target) {
                throw new \InvalidArgumentException('Geçersiz seçim.');
            }
            $names[$source] = basename($source);
        }
        if ($this->stat($domain, $target)) {
            throw new \InvalidArgumentException('Bu arşiv zaten var.');
        }
        foreach ($names as $source => $name) {
            $this->validate($domain, $source);
        }
        $script = <<<'PHP'
            if (!chdir($argv[1]) || getcwd() !== $argv[1]) exit(1);
            $zip = new ZipArchive();
            if ($zip->open($argv[2], ZipArchive::CREATE | ZipArchive::EXCL) !== true) exit(1);
            function appendEntry(ZipArchive $zip, string $path): void {
                if (is_link($path)) return;
                if (is_dir($path)) {
                    if (!$zip->addEmptyDir($path)) throw new RuntimeException();
                    foreach (new FilesystemIterator($path) as $entry) appendEntry($zip, $entry->getPathname());
                } elseif (!is_file($path) || !$zip->addFile($path, $path)) {
                    throw new RuntimeException();
                }
            }
            foreach (array_slice($argv, 3) as $name) appendEntry($zip, $name);
            exit($zip->numFiles && $zip->close() ? 0 : 1);
            PHP;
        $this->process($domain, '/usr/bin/php', '-r', $script, '--', $dir, basename($target), ...array_values($names))->mustRun();
    }

    private function createEntry(Domain $domain, string $path, string|\SplFileInfo|null $content): void
    {
        $resolved = $this->resolve($domain, $path);
        $this->validate($domain, dirname($resolved));

        // Use exclusive creation under the site identity, including for uploads.
        $script = <<<'PHP'
            if (!chdir($argv[1]) || !str_starts_with(getcwd().'/', $argv[2].'/')) {
                exit(1);
            }
            if ($argv[4] === 'directory') {
                exit(mkdir($argv[3], 0750) ? 0 : 1);
            }
            $file = fopen($argv[3], 'xb');
            if (!$file) exit(1);
            if (stream_copy_to_stream(STDIN, $file) === false || !fflush($file)) {
                fclose($file);
                unlink($argv[3]);
                exit(1);
            }
            PHP;
        $process = $this->process(
            $domain, '/usr/bin/php', '-r', $script, '--',
            dirname($resolved), rtrim($domain->userHome(), '/'), basename($resolved),
            $content === null ? 'directory' : 'file',
        );
        if (!$content instanceof \SplFileInfo) {
            $process->setInput($content);
            $process->mustRun();

            return;
        }

        $stream = fopen($content->getPathname(), 'rb');
        if (false === $stream) {
            throw new \RuntimeException('Yüklenen dosya okunamadı.');
        }
        try {
            $process->setInput($stream);
            $process->mustRun();
        } finally {
            fclose($stream);
        }
    }

    public function delete(Domain $domain, string $path, bool $isDirectory = false): void
    {
        $resolved = $this->resolve($domain, $path);
        if ($resolved === $domain->userHome()) {
            throw new \InvalidArgumentException('Site ana dizini silinemez.');
        }
        $this->validate($domain, $resolved);

        $args = ['/bin/rm'];
        if ($isDirectory) {
            $args[] = '-r';
        }
        $args[] = '--';
        $args[] = $resolved;
        $this->process($domain, ...$args)->mustRun();
    }

    private function transfer(Domain $domain, string $sourcePath, string $destinationPath): array
    {
        $source = $this->resolve($domain, $sourcePath);
        $destination = $this->resolve($domain, $destinationPath);
        if ($source === $domain->userHome() || $destination === $domain->userHome()
            || $source === $destination || str_starts_with($destination, $source.'/')) {
            throw new \InvalidArgumentException('Geçersiz kaynak veya hedef.');
        }

        $this->validate($domain, $source);
        $this->validate($domain, dirname($destination));
        if (null !== $this->stat($domain, $destination)) {
            throw new \InvalidArgumentException('Bu ad kullanılamıyor.');
        }

        return [$source, $destination];
    }

    public function rename(Domain $domain, string $sourcePath, string $destinationPath): void
    {
        [$source, $destination] = $this->transfer($domain, $sourcePath, $destinationPath);

        $this->process($domain, '/bin/mv', '-nT', '--', $source, $destination)->mustRun();
    }

    public function copy(Domain $domain, string $sourcePath, string $destinationPath, bool $recursive = true): void
    {
        [$source, $destination] = $this->transfer($domain, $sourcePath, $destinationPath);
        $this->process($domain, '/bin/cp', $recursive ? '-RnT' : '-nT', '--', $source, $destination)->mustRun();
    }

    public function chmod(Domain $domain, string $path, string $permissions): void
    {
        if (!preg_match('/^0?[0-7]{3}$/D', $permissions)) {
            throw new \InvalidArgumentException(sprintf('Invalid permissions "%s"', $permissions));
        }

        $resolved = $this->resolve($domain, $path);
        $this->validate($domain, $resolved);

        $this->process($domain, '/bin/chmod', '--', $permissions, $resolved)->mustRun();
    }

    /**
     * Dizin ağacında tip bazlı izin resetleme:
     * dosyalara 644, dizinlere 755.
     */
    public function resetPermissions(Domain $domain, string $directory): void
    {
        $resolved = $this->resolve($domain, $directory);
        $this->validate($domain, $resolved);

        $command = new Command();
        $command->setName('FileManagerPermissions');
        $command->setCommand(sprintf(
            '/usr/bin/sudo -n /usr/bin/find -P %s -type f -exec /bin/chmod 644 -- {} + -o -type d -exec /bin/chmod 755 -- {} +',
            escapeshellarg($resolved),
        ));
        $this->executor->execute($command, 120);
    }

    public function chown(Domain $domain, string $path, string $user, bool $recursive): void
    {
        $resolved = $this->resolve($domain, $path);
        $this->validate($domain, $resolved);

        if ($user !== $this->siteUser($domain)) {
            throw new \InvalidArgumentException('Sahip bu siteye ait olmalıdır.');
        }
        $chownCommand = new ChownCommand();
        $chownCommand->setFile($resolved);
        $chownCommand->setUser($user);
        $chownCommand->setGroup($user);
        $chownCommand->setRecursive($recursive);
        $this->executor->execute($chownCommand, 30);
    }

    public function archive(Domain $domain, string $sourcePath, string $targetFile): string
    {
        $source = $this->resolve($domain, $sourcePath);
        $target = $this->resolve($domain, $targetFile);
        $this->validate($domain, $source);
        $this->validate($domain, dirname($target));

        if ($source === $domain->userHome() || $this->stat($domain, $target) || str_starts_with($target, $source.'/')) {
            throw new \InvalidArgumentException('Geçersiz arşiv hedefi.');
        }
        $this->process($domain, '/bin/tar', '-czf', $target, '-C', dirname($source), '--', basename($source))->setTimeout(300)->mustRun();

        return $target;
    }

    public function extract(Domain $domain, string $archivePath, string $destinationDirectory): void
    {
        $archive = $this->resolve($domain, $archivePath);
        $destination = $this->resolve($domain, $destinationDirectory);
        $this->validate($domain, $archive);
        $this->validate($domain, $destination);

        $this->process($domain, '/bin/tar', '--extract', '--keep-old-files',
            '--no-same-owner', '--no-same-permissions', '--file', $archive, '--directory', $destination)->setTimeout(300)->mustRun();
    }
}
