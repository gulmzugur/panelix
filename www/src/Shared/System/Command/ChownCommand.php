<?php

declare(strict_types=1);

namespace App\Shared\System\Command;

use App\Shared\System\Command;

class ChownCommand extends Command
{
    private ?string $file = null;
    private ?string $user = null;
    private ?string $group = null;
    private bool $recursive = false;

    public function command(): string
    {
        if (!$this->command) {
            $recursiveFlag = $this->recursive() ? ' -R' : '';
            $this->command = sprintf(
                '/usr/bin/sudo /bin/chown%s %s:%s %s',
                $recursiveFlag,
                escapeshellarg($this->user()),
                escapeshellarg($this->group()),
                escapeshellarg($this->file())
            );
        }

        return $this->command;
    }

    public function setFile(string $file): void
    {
        $this->file = $file;
    }

    public function file(): ?string
    {
        return $this->file;
    }

    public function setUser(string $user): void
    {
        $this->user = $user;
    }

    public function user(): ?string
    {
        return $this->user;
    }

    public function setGroup(string $group): void
    {
        $this->group = $group;
    }

    public function group(): ?string
    {
        return $this->group;
    }

    public function setRecursive(bool $recursive): void
    {
        $this->recursive = $recursive;
    }

    public function recursive(): bool
    {
        return $this->recursive;
    }
}