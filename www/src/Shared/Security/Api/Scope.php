<?php

declare(strict_types=1);

namespace App\Shared\Security\Api;

#[\Attribute(\Attribute::TARGET_METHOD | \Attribute::TARGET_CLASS)]
final class Scope
{
    private const LEVELS = ['read' => 1, 'write' => 2, 'admin' => 3];

    public function __construct(public readonly string $scope)
    {
    }

    public static function valid(string $scope): bool
    {
        return isset(self::LEVELS[$scope]);
    }

    /** @param list<string>|null $granted Null inherits the user's permissions, an empty list grants nothing. */
    public static function allows(?array $granted, string $required): bool
    {
        if (!self::valid($required)) {
            return false;
        }
        if ($granted === null) {
            return true;
        }

        foreach ($granted as $scope) {
            if (is_string($scope) && (self::LEVELS[$scope] ?? 0) >= self::LEVELS[$required]) {
                return true;
            }
        }

        return false;
    }
}
