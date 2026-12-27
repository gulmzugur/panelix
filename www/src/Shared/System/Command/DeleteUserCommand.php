<?php

declare(strict_types=1);

namespace App\Shared\System\Command;

use App\Shared\System\Command;

/**
 * Linux kullanıcı silme VO — userdel -r (home diziniyle beraber).
 */
class DeleteUserCommand extends Command
{
    private ?string $userName = null;

    public function command(): string
    {
        if (!$this->command) {
            $this->command = sprintf('/usr/bin/sudo /usr/sbin/userdel -r %s', escapeshellarg($this->user()));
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