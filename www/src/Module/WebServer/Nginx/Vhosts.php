<?php

declare(strict_types=1);

namespace App\Module\WebServer\Nginx;

use App\Module\Site\Entity\Domain;
use App\Module\WebServer\Command\NginxConfigTestCommand;
use App\Shared\System\Command;
use App\Shared\System\CommandExecutor;
use App\Shared\System\Command\CatFileCommand;
use App\Shared\System\Command\CopyFileCommand;
use App\Shared\System\Command\CreateDirectoryCommand;
use App\Shared\System\Command\DeleteFileCommand;
use App\Shared\System\Command\WriteFileCommand;
use Psr\Log\LoggerInterface;

/**
 * vhost dosyalarını üretir ve /etc/nginx/sites-enabled/<domain>.conf'a yazar.
 */
class Vhosts
{
    public function __construct(
        private readonly CommandExecutor $commandExecutor,
        private readonly LoggerInterface $logger,
        private readonly Renderer $renderer,
    ) {
    }

    public function create(Domain $domain): void
    {
        $file = $this->path($domain);
        $template = $this->renderer->render($domain);
        $limits = '/etc/nginx/limits/'.$domain->getDomainName().'.conf';
        $directory = new CreateDirectoryCommand();
        $directory->setDirectory('/etc/nginx/limits');
        $this->commandExecutor->execute($directory, 10);
        $this->write($limits, '');

        try {
            $this->write($file, $template);
            $this->reload();
        } catch (\Throwable $error) {
            $this->cleanup($file);
            $this->cleanup($limits);

            throw $error;
        }
    }

    public function update(Domain $domain, ?string $template = null, ?callable $commit = null): void
    {
        $file = $this->path($domain);
        $content = $template === null
            ? $this->renderer->render($domain)
            : Renderer::applySiteAccess($template, $domain->webSuspended());
        $this->change($file, fn () => $this->write($file, $content), $commit);
    }

    public function optimize(Domain $domain, callable $commit): string
    {
        if (!$domain->account()?->active() || $domain->webSuspended()) {
            throw new \DomainException('Site etkin değil.');
        }

        $current = new CatFileCommand();
        $current->setFile($this->path($domain));
        $this->commandExecutor->execute($current, 10);
        // Regenerating a manually edited vhost would discard those changes.
        if ($current->output() !== trim($this->renderer->render($domain))) {
            throw new \DomainException('Özel Nginx yapılandırması korundu. Değişiklik yapılmadı.');
        }
        if ($domain->gzipEnabled()) {
            return 'Site için metin sıkıştırması zaten etkin.';
        }

        $domain->setGzipEnabled(true);
        try {
            $this->update($domain, null, $commit);
        } catch (\Throwable $error) {
            $domain->setGzipEnabled(false);
            throw $error;
        }

        return 'Site için metin sıkıştırması etkinleştirildi.';
    }

    public function remove(Domain $domain): void
    {
        $file = $this->path($domain);
        clearstatcache(true, $file);
        if (is_file($file) || is_link($file) || !is_readable(dirname($file))) {
            $this->change($file, fn () => $this->delete($file));
        }
        $this->cleanup('/etc/nginx/limits/'.$domain->getDomainName().'.conf');
    }

    private function change(string $file, callable $apply, ?callable $commit = null): void
    {
        $backup = $file.'.'.bin2hex(random_bytes(8)).'.bak';
        $this->copy($file, $backup);
        try {
            $apply();
            $this->reload();
            if ($commit !== null) {
                $commit();
            }
        } catch (\Throwable $error) {
            // Keep the backup if restoring the configuration also fails.
            $this->copy($backup, $file);
            $this->reload();
            $this->cleanup($backup);

            throw $error;
        }

        $this->cleanup($backup);
    }

    private function path(Domain $domain): string
    {
        $name = $domain->getDomainName();
        if (!filter_var($name, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) {
            throw new \InvalidArgumentException('Invalid domain name.');
        }

        return '/etc/nginx/sites-enabled/'.$name.'.conf';
    }

    private function write(string $file, string $content): void
    {
        $command = new WriteFileCommand();
        $command->setFile($file);
        $command->setContent($content);
        $this->commandExecutor->execute($command, 20);
    }

    private function copy(string $source, string $destination): void
    {
        $command = new CopyFileCommand();
        $command->setSourceFile($source);
        $command->setDestinationFile($destination);
        $this->commandExecutor->execute($command, 10);
    }

    private function delete(string $file): void
    {
        $command = new DeleteFileCommand();
        $command->setFile($file);
        $this->commandExecutor->execute($command, 10);
    }

    private function cleanup(string $file): void
    {
        try {
            $this->delete($file);
        } catch (\Exception $error) {
            $this->logger->error($error->getMessage());
        }
    }

    private function reload(): void
    {
        $test = new NginxConfigTestCommand();
        try {
            $this->commandExecutor->execute($test, 20);
        } catch (\RuntimeException $error) {
            if (!str_contains((string) $test->output(), 'test failed')) {
                throw $error;
            }

            throw new \RuntimeException('Nginx configuration is invalid.', 0, $error);
        }
        if (!$test->successful()) {
            throw new \RuntimeException('Invalid vhost configuration.');
        }

        $reload = new Command();
        $reload->setName('NginxReload');
        $reload->setCommand('/usr/bin/sudo -n /usr/sbin/nginx -s reload');
        $this->commandExecutor->execute($reload, 30);
    }
}
