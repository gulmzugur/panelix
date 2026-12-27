<?php

declare(strict_types=1);

namespace App\Tests\Unit\Module\Mail;

use App\Module\Mail\Service\DeliverySummary;
use PHPUnit\Framework\TestCase;

final class DeliverySummaryTest extends TestCase
{
    public function testDeliveryWindowsIncludeNewYearWithoutInventingUndatedCounts(): void
    {
        $now = new \DateTimeImmutable('2026-01-02 15:30:00');
        $rows = [
            ['msg' => 'Dec 31 17:00:00 postfix/smtp status=sent', 'direction' => 'Giden'],
            ['msg' => '2026-01-02T11:00:00 postfix/local status=sent', 'direction' => 'Gelen'],
            ['msg' => '2026-01-02T12:00:00 postfix/local status=deferred', 'direction' => 'Gelen'],
            ['msg' => '2025-12-15T12:00:00 postfix/smtp status=bounced', 'direction' => 'Giden'],
            ['msg' => '2026-01-02T12:00:00 postfix/smtpd reject: spam', 'direction' => 'Gelen'],
        ];
        $summary = DeliverySummary::fromRows($rows, 7, $now);
        self::assertSame(2, $summary['delivered']);
        self::assertSame(1, $summary['received'][6]);
        self::assertSame(1, $summary['sent'][4]);
        self::assertSame(1, $summary['delayed']);
        self::assertSame(1, $summary['rejected']);
        self::assertSame(0, $summary['bounced']);
        self::assertSame(1, DeliverySummary::fromRows($rows, 30, $now)['bounced']);
        self::assertFalse(DeliverySummary::fromRows([], 30, $now)['observed']);
    }
}
