<?php

declare(strict_types=1);

namespace App\Shared\System\Command;

final class ServiceRestartCommand extends ServiceCommand
{
    protected function action(): string
    {
        return 'restart';
    }
}
