<?php

declare(strict_types=1);

namespace App\Shared\Database;

use Symfony\Component\Routing\Requirement\Requirement;

final class Uuid
{
    public static function parse(string $value): ?string
    {
        $uuid = strtolower($value);

        return preg_match('/^'.Requirement::UUID_V4.'$/D', $uuid) === 1 ? $uuid : null;
    }
}
