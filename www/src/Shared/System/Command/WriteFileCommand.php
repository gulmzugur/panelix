<?php

declare(strict_types=1);

namespace App\Shared\System\Command;

use App\Shared\System\Command;

// CommandExecutor streams the content over stdin, preserving exact bytes.
class WriteFileCommand extends Command
{
    private ?string $file = null;
    private ?string $content = null;

    public function command(): string
    {
        if (!$this->command) {
            $this->command = sprintf('/usr/bin/sudo /bin/tee %s > /dev/null', escapeshellarg($this->file()));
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

    public function setContent(string $content): void
    {
        $this->content = $content;
    }

    public function content(): ?string
    {
        return $this->content;
    }
}