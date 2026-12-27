<?php

declare(strict_types=1);

namespace App\Module\Site\Command;

use App\Shared\System\Command;

class DeleteCrontabCommand extends Command
{
    private ?string $userName = null;

    public function command(): string
    {
        if (!$this->command) {
            $this->command = sprintf('/usr/bin/sudo /usr/bin/crontab -r -u %s', escapeshellarg($this->user()));
        }

        return $this->command;
    }

    public function successful(): bool
    {
        return true;
    }

    public function setUserName(string $userName): void
    {
        $this->userName = $userName;
    }

    public function user(): ?string
    {
        return $this->userName;
    }
}