<?php

declare(strict_types=1);

namespace App\Shared\System\Command;

use App\Shared\System\Command;

/**
 * Kullanıcıyı gruplara ekleme VO (-aG: mevcut gruplar korunur).
 * SSH/reseller kullanıcılarının domain site-user gruplarına üyeliği böyle verilir.
 */
class UsermodGroupCommand extends Command
{
    private ?string $userName = null;
    private array $groups = [];

    public function command(): string
    {
        if (!$this->command) {
            $this->command = sprintf(
                '/usr/bin/sudo /usr/sbin/usermod -aG %s %s',
                escapeshellarg(implode(',', $this->groups())),
                escapeshellarg($this->user())
            );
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

    public function setGroups(array $groups): void
    {
        $this->groups = $groups;
    }

    public function groups(): array
    {
        return $this->groups;
    }
}