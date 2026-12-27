<?php

declare(strict_types=1);

namespace App\Shared\System\Command;

use App\Shared\System\Command;

/**
 * Kullanıcı parola değiştirme VO — chpasswd (pipe ile beslenir).
 */
class ChangeUserPasswordCommand extends Command
{
    private ?string $userName = null;
    private ?string $password = null;

    public function command(): string
    {
        $script = <<<'PHP'
            $user = $argv[1];
            $info = posix_getpwnam($user);
            if (!$info || $info['uid'] < 1000 || !str_starts_with($info['dir'], '/home/')) exit(1);
            $password = stream_get_contents(STDIN);
            if ($password === '' || strpbrk($password, "\n\r\0") !== false) exit(1);
            $process = proc_open(['/usr/sbin/chpasswd'], [0 => ['pipe','r']], $pipes);
            if (!$process) exit(1);
            fwrite($pipes[0], $user.':'.$password."\n");
            fclose($pipes[0]);
            exit(proc_close($process));
            PHP;
        return '/usr/bin/sudo -n /usr/bin/php -r '.escapeshellarg($script).' -- '.escapeshellarg($this->user());
    }

    public function setUserName(string $userName): void
    {
        $this->userName = $userName;
    }

    public function user(): ?string
    {
        return $this->userName;
    }

    public function setPassword(#[\SensitiveParameter] string $password): void
    {
        $this->password = $password;
    }

    public function password(): ?string
    {
        return $this->password;
    }
}