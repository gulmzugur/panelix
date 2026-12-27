<?php

declare(strict_types=1);

namespace App\Shared\System\Command;

use App\Shared\System\Command;

class CopyFileCommand extends Command
{
    private ?string $sourceFile = null;
    private ?string $destinationFile = null;

    public function command(): string
    {
        if (!$this->command) {
            $this->command = sprintf(
                '/usr/bin/sudo /bin/cp -a %s %s',
                escapeshellarg($this->source()),
                escapeshellarg($this->destination())
            );
        }

        return $this->command;
    }

    public function setSourceFile(string $sourceFile): void
    {
        $this->sourceFile = $sourceFile;
    }

    public function source(): ?string
    {
        return $this->sourceFile;
    }

    public function setDestinationFile(string $destinationFile): void
    {
        $this->destinationFile = $destinationFile;
    }

    public function destination(): ?string
    {
        return $this->destinationFile;
    }
}