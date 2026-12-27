<?php

declare(strict_types=1);

namespace App\Shared\System\Command;

use App\Shared\System\Command;

class CheckIfFileExistsCommand extends Command
{
    private ?string $file = null;

    public function command(): string
    {
        if (!$this->command) {
            $this->command = sprintf('/usr/bin/test -f %s', escapeshellarg($this->file()));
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
}