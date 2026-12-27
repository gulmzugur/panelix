<?php

declare(strict_types=1);

namespace App\Module\Deploy\Git;

use App\Shared\System\Command;

/**
 * git CLI komutları.
 */
class GitCommand extends Command
{
    private array $args = [];
    private ?string $workingDirectory = null;

    public function args(array $args): void
    {
        $this->args = $args;
    }

    public function setWorkingDirectory(?string $dir): void
    {
        $this->workingDirectory = $dir;
    }

    public function command(): string
    {
        if (!$this->command) {
            if (!$this->runAsUser() || $this->runAsUser() === 'root') {
                throw new \RuntimeException('Site kullanıcısı gerekli.');
            }
            $directory = $this->workingDirectory ? ' -C '.escapeshellarg($this->workingDirectory) : '';
            $this->command = sprintf(
                '/usr/bin/sudo -n -u %s -- /usr/bin/git%s %s',
                escapeshellarg($this->runAsUser()), $directory, implode(' ', $this->args)
            );
        }

        return $this->command;
    }

    public function successful(): bool
    {
        return true;
    }
}