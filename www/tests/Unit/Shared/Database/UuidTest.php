<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Database;

use App\Shared\Database\Uuid;
use PHPUnit\Framework\TestCase;

final class UuidTest extends TestCase
{
    public function testOnlyCanonicalVersionFourIdentifiersAreAccepted(): void
    {
        $uuid = '479a09be-566a-4c9f-9cb1-d30eb82b150a';
        self::assertSame($uuid, Uuid::parse($uuid));
        self::assertSame($uuid, Uuid::parse(strtoupper($uuid)));

        foreach ([
            '', '1', ' '.$uuid, $uuid."\n", str_replace('-', '', $uuid),
            '479a09be-566a-7c9f-9cb1-d30eb82b150a',
            '479a09be-566a-4c9f-0cb1-d30eb82b150a',
        ] as $value) {
            self::assertNull(Uuid::parse($value));
        }
    }
}
