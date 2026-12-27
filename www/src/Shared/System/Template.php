<?php

declare(strict_types=1);

namespace App\Shared\System;

final class Template
{
    private const ROOT = __DIR__.'/../../../../services/';

    public static function render(string $name, array $values): string
    {
        if (!preg_match('~^[a-z0-9]+(?:/[a-z0-9]+(?:\.[a-z]+)?)+$~D', $name)) {
            throw new \InvalidArgumentException('Invalid service template.');
        }
        $source = file_get_contents(self::ROOT.$name);
        if (false === $source || '' === trim($source)) {
            throw new \RuntimeException('Missing service template: '.$name);
        }

        return preg_replace_callback('/{{([A-Za-z]+)}}/', static function (array $match) use ($values): string {
            $value = $values[$match[1]] ?? null;
            if ((!is_int($value) && !is_string($value)) || strpbrk((string) $value, "\r\n\0") !== false) {
                throw new \InvalidArgumentException('Invalid template value: '.$match[1]);
            }

            return (string) $value;
        }, $source);
    }
}
