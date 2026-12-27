<?php

namespace App\Tests\Unit\Module\Backup;

use App\Module\Backup\Service\CronExpressionMatcher;
use PHPUnit\Framework\TestCase;

class CronExpressionMatcherTest extends TestCase
{
    private CronExpressionMatcher $matcher;

    protected function setUp(): void
    {
        $this->matcher = new CronExpressionMatcher();
    }

    private function time(string $spec): \DateTimeImmutable
    {
        return new \DateTimeImmutable($spec);
    }

    private function schedule(string $mi, string $h, string $d, string $mo, string $dw): array
    {
        return ['minute' => $mi, 'hour' => $h, 'dayOfMonth' => $d, 'month' => $mo, 'dayOfWeek' => $dw];
    }

    public function testMatchesBasicMinuteHour(): void
    {
        $s = $this->schedule('30', '2', '*', '*', '*');

        $this->assertTrue($this->matcher->matches($s, $this->time('2026-10-09 02:30:00')));
        $this->assertFalse($this->matcher->matches($s, $this->time('2026-10-09 02:29:00')));
        $this->assertFalse($this->matcher->matches($s, $this->time('2026-10-09 03:30:00')));
    }

    public function testMatchesStep(): void
    {
        $s = $this->schedule('*/15', '*', '*', '*', '*');

        $this->assertTrue($this->matcher->matches($s, $this->time('2026-10-09 14:45:00')));
        $this->assertTrue($this->matcher->matches($s, $this->time('2026-10-09 14:00:00')));
        $this->assertFalse($this->matcher->matches($s, $this->time('2026-10-09 14:44:00')));
    }

    public function testMatchesRangeDayOfWeek(): void
    {
        $s = $this->schedule('0', '3', '*', '*', '1-5');

        // 2026-10-07 Çarşamba, 2026-10-10 Cumartesi
        $this->assertTrue($this->matcher->matches($s, $this->time('2026-10-07 03:00:00')));
        $this->assertFalse($this->matcher->matches($s, $this->time('2026-10-10 03:00:00')));
    }

    public function testSundayAsZeroAndSeven(): void
    {
        $sunday = $this->time('2026-10-11 00:00:00');

        $this->assertTrue($this->matcher->matches($this->schedule('0', '0', '*', '*', '0'), $sunday));
        $this->assertTrue($this->matcher->matches($this->schedule('0', '0', '*', '*', '7'), $sunday));
    }

    public function testMatchesListAndStepHour(): void
    {
        $this->assertTrue($this->matcher->matches($this->schedule('0,30', '*', '*', '*', '*'), $this->time('2026-10-09 10:30:00')));
        $this->assertFalse($this->matcher->matches($this->schedule('0,30', '*', '*', '*', '*'), $this->time('2026-10-09 10:31:00')));
        $this->assertTrue($this->matcher->matches($this->schedule('5', '*/6', '*', '*', '*'), $this->time('2026-10-09 18:05:00')));
    }

    public function testMatchesDayOfMonth(): void
    {
        $s = $this->schedule('0', '2', '1', '*', '*');

        $this->assertTrue($this->matcher->matches($s, $this->time('2026-10-01 02:00:00')));
        $this->assertFalse($this->matcher->matches($s, $this->time('2026-10-02 02:00:00')));
    }

    public function testIsDueBetweenDailyPlan(): void
    {
        $s = $this->schedule('30', '2', '*', '*', '*');

        // lastRun tam vaktinden 10sn sonra — sonraki gece 02:30 due
        $this->assertTrue($this->matcher->dueBetween($s, $this->time('2026-10-08 02:30:10'), $this->time('2026-10-09 02:35:00')));
        // vakti henüz gelmedi
        $this->assertFalse($this->matcher->dueBetween($s, $this->time('2026-10-09 02:35:00'), $this->time('2026-10-09 02:50:00')));
    }

    public function testIsDueBetweenEveryFiveMinutes(): void
    {
        $s = $this->schedule('*/5', '*', '*', '*', '*');

        $this->assertTrue($this->matcher->dueBetween($s, $this->time('2026-10-09 02:30:00'), $this->time('2026-10-09 02:45:00')));
        $this->assertTrue($this->matcher->dueBetween($s, $this->time('2026-10-09 02:44:00'), $this->time('2026-10-09 02:45:00')));
        $this->assertFalse($this->matcher->dueBetween($s, $this->time('2026-10-09 02:45:30'), $this->time('2026-10-09 02:45:59')));
    }

    public function testIsDueBetweenNeverRun(): void
    {
        $s = $this->schedule('*/5', '*', '*', '*', '*');

        $this->assertTrue($this->matcher->dueBetween($s, $this->time('2026-10-09 02:44:00'), $this->time('2026-10-09 02:44:30')));
    }
}
