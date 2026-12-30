<?php

declare(strict_types=1);

namespace App\Shared\System\Command;

use App\Shared\System\Command;

final class FtpPasswordCommand extends Command
{
    public function __construct(#[\SensitiveParameter] private readonly string $password)
    {
        if (preg_match('/[\r\n\x00]/', $password) || $password === '') {
            throw new \InvalidArgumentException('Invalid FTP password.');
        }
    }

    public function input(): string
    {
        return $this->password."\n".$this->password."\n";
    }
}
