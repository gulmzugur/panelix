<?php

declare(strict_types=1);

namespace App\Module\Monitoring\Command;

use App\Shared\System\Command;

class TailCommand extends Command
{
    private ?string $file = null;
    private int $numberOfLines = 20;

    public function command(): string
    {
        if (!$this->command) {
            $this->command = sprintf(
                '/usr/bin/sudo /usr/bin/tail -n %s %s',
                $this->numberOfLines(),
                escapeshellarg($this->file())
            );
        }

        return $this->command;
    }

    public function successful(): bool
    {
        return true;
    }

    public function setFile(string $file): void
    {
        $this->file = $file;
    }

    public function file(): ?string
    {
        return $this->file;
    }

    public function setNumberOfLines(int $numberOfLines): void
    {
        $this->numberOfLines = $numberOfLines;
    }

    public function numberOfLines(): int
    {
        return $this->numberOfLines;
    }
}