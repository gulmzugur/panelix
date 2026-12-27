<?php

declare(strict_types=1);

namespace App\Shared\System\Command;

use App\Shared\System\Command;

/**
 * Linux kullanıcı oluşturma VO — useradd -m (home dizinini beraber yaratır).
 * Home üst dizini hazır olmalı (AbstractDomainCreator önce hesap dizinini açar).
 */
class CreateUserCommand extends Command
{
    private ?string $userName = null;
    private ?string $homeDirectory = null;
    private ?string $shell = null;
    private ?string $primaryGroup = null;

    public function command(): string
    {
        if (!$this->command) {
            $this->command = sprintf(
                '/usr/bin/sudo /usr/sbin/useradd -m -d %s -s %s %s %s',
                escapeshellarg($this->homeDirectory()),
                escapeshellarg($this->shell()),
                $this->primaryGroup() !== null ? sprintf('-g %s', escapeshellarg($this->primaryGroup())) : '',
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

    public function setHomeDirectory(string $homeDirectory): void
    {
        $this->homeDirectory = $homeDirectory;
    }

    public function homeDirectory(): ?string
    {
        return $this->homeDirectory;
    }

    public function setShell(string $shell): void
    {
        $this->shell = $shell;
    }

    public function shell(): ?string
    {
        return $this->shell;
    }

    public function setPrimaryGroup(?string $primaryGroup): void
    {
        $this->primaryGroup = $primaryGroup;
    }

    public function primaryGroup(): ?string
    {
        return $this->primaryGroup;
    }
}