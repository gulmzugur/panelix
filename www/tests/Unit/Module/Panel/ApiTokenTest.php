<?php

declare(strict_types=1);

namespace App\Tests\Unit\Module\Panel;

use App\Module\Panel\Entity\ApiToken;
use PHPUnit\Framework\TestCase;

final class ApiTokenTest extends TestCase
{
    /** @dataProvider permissions */
    public function testEffectivePermissions(?array $scopes, array $expected): void
    {
        $token = new ApiToken();
        $token->setScopes($scopes);
        foreach (['read', 'write', 'admin', 'unknown'] as $permission) {
            self::assertSame(in_array($permission, $expected, true), $token->grants($permission), $permission);
        }
    }

    public static function permissions(): iterable
    {
        yield 'inherit' => [null, ['read', 'write', 'admin']];
        yield 'explicitly disabled' => [[], []];
        yield 'read only' => [['read'], ['read']];
        yield 'write includes read' => [['write'], ['read', 'write']];
        yield 'admin includes write' => [['admin'], ['read', 'write', 'admin']];
        yield 'multiple scopes' => [['read', 'write'], ['read', 'write']];
    }

    public function testInvalidScopeDoesNotPartiallyElevatePermissions(): void
    {
        $token = new ApiToken();
        $token->setScopes(['read']);
        try {
            $token->setScopes(['admin', 'unknown']);
            self::fail('Invalid scope accepted');
        } catch (\InvalidArgumentException) {
            self::assertSame(['read'], $token->scopes());
        }
    }

    public function testRevocationErasesTheCopyAndPreservesTheFirstTimestamp(): void
    {
        $token = new ApiToken();
        $token->storeCopy('prefix', 'fixture');
        $token->revoke();
        $first = $token->revokedAt();
        self::assertTrue($token->revoked());
        self::assertNull($token->encrypted());
        $token->revoke();
        self::assertSame($first, $token->revokedAt());
    }
}
