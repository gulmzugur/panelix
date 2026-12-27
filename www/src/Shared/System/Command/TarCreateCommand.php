<?php

declare(strict_types=1);

namespace App\Shared\System\Command;

use App\Shared\System\Command;

class TarCreateCommand extends Command
{
    private ?string $sourceFile = null;
    private ?string $targetFile = null;

    public function command(): string
    {
        if (!$this->command) {
            $this->command = sprintf(
                '/usr/bin/sudo /bin/tar -czf %s -C %s .',
                escapeshellarg($this->targetFile()),
                escapeshellarg($this->source())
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

    public function setTargetFile(string $targetFile): void
    {
        $this->targetFile = $targetFile;
    }

    public function targetFile(): ?string
    {
        return $this->targetFile;
    }
}