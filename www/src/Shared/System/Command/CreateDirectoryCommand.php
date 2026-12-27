<?php

declare(strict_types=1);

namespace App\Shared\System\Command;

use App\Shared\System\Command;

class CreateDirectoryCommand extends Command
{
    private ?string $directory = null;

    public function command(): string
    {
        if (!$this->command) {
            $this->command = sprintf('/usr/bin/sudo /bin/mkdir -p %s', escapeshellarg($this->directory()));
        }

        return $this->command;
    }

    public function setDirectory(string $directory): void
    {
        $this->directory = $directory;
    }

    public function directory(): ?string
    {
        return $this->directory;
    }
}