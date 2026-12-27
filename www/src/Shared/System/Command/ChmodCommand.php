<?php

declare(strict_types=1);

namespace App\Shared\System\Command;

use App\Shared\System\Command;

class ChmodCommand extends Command
{
    private ?string $file = null;
    private ?string $permissions = null;

    public function command(): string
    {
        if (!$this->command) {
            $this->command = sprintf(
                '/usr/bin/sudo /bin/chmod %s %s',
                escapeshellarg($this->permissions()),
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

    public function setPermissions(string $permissions): void
    {
        $this->permissions = $permissions;
    }

    public function permissions(): ?string
    {
        return $this->permissions;
    }
}