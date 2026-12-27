<?php

declare(strict_types=1);

namespace App\Shared\System\Command;

use App\Shared\System\Command;

/**
 * Kullanıcının tüm süreçlerini öldürme VO (pkill -9) — domain silme öncesi çağrılır.
 */
class KillUserProcessesCommand extends Command
{
    private ?string $userName = null;

    public function command(): string
    {
        if (!$this->command) {
            $this->command = sprintf('/usr/bin/sudo /usr/bin/pkill -9 -u %s', escapeshellarg($this->user()));
        }

        return $this->command;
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