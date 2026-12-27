<?php

declare(strict_types=1);

namespace App\Module\Backup\Service;

/**
 * Standart 5 alanlı cron ifadesi eşleştirici (BackupPlan schedule alanları).
 * Desteklenen: yıldız, adım (yıldız/n), aralık (a-b), liste (a,b,c) ve düz sayılar.
 * dayOfWeek: 0 ve 7 = Pazar.
 */
class CronExpressionMatcher
{
    public function matches(array $schedule, \DateTimeInterface $time): bool
    {
        return $this->matchField((string)($schedule['minute'] ?? '*'), (int)$time->format('i'), 0, 59)
            && $this->matchField((string)($schedule['hour'] ?? '*'), (int)$time->format('G'), 0, 23)
            && $this->matchDayOfMonth((string)($schedule['dayOfMonth'] ?? '*'), $time)
            && $this->matchField((string)($schedule['month'] ?? '*'), (int)$time->format('n'), 1, 12)
            && $this->matchDayOfWeek((string)($schedule['dayOfWeek'] ?? '*'), $time);
    }

    /**
     * [lastRunAt, now] aralığında planlanmış bir dakika var mı — due kontrolü.
     * Cron çağrı aralığındaki kaymaları telafi eder. Tarama 1440 dakika ile sınırlıdır.
     */
    public function dueBetween(array $schedule, \DateTimeImmutable $lastRunAt, \DateTimeImmutable $now): bool
    {
        $cursor = $lastRunAt->modify('+1 minute')->setTime(
            (int)$lastRunAt->modify('+1 minute')->format('G'),
            (int)$lastRunAt->modify('+1 minute')->format('i'),
            0
        );

        $limit = $now->modify('+1 minute');

        $iterations = 0;

        while ($cursor < $limit) {
            if (++$iterations > 1440) {
                // 1 günden eski lastRun — "geçti mi" pratik kontrolü:
                // son 24 saatte eşleşen bir dakika var mı
                $dayAgo = $now->modify('-24 hours')->setTime((int)$now->format('G'), (int)$now->format('i'), 0);

                for ($probe = $dayAgo; $probe <= $now; $probe = $probe->modify('+1 minute')) {
                    if ($this->matches($schedule, $probe)) {
                        return true;
                    }
                }

                return false;
            }

            if ($this->matches($schedule, $cursor)) {
                return true;
            }

            $cursor = $cursor->modify('+1 minute');
        }

        return false;
    }

    private function matchDayOfMonth(string $field, \DateTimeInterface $time): bool
    {
        return $this->matchField($field, (int)$time->format('j'), 1, 31);
    }

    private function matchDayOfWeek(string $field, \DateTimeInterface $time): bool
    {
        $dow = (int)$time->format('w'); // 0=Pazar

        if ($dow === 0 && preg_match('/(^|[,\-\/])7(\b|[,\/\-])/', $field)) {
            // 7 → Pazar kabulü
            $field = str_replace('7', '0', $field);
        }

        return $this->matchField($field, $dow, 0, 6);
    }

    private function matchField(string $field, int $value, int $min, int $max): bool
    {
        $field = strtolower(trim($field));

        if ($field === '*' || $field === '') {
            return true;
        }

        foreach (preg_split('/,/', $field) as $part) {
            $part = trim($part);

            if ($part === '') {
                continue;
            }

            $step = 1;

            if (str_contains($part, '/')) {
                [$part, $stepRaw] = explode('/', $part, 2);

                if (!ctype_digit($stepRaw) || (int)$stepRaw < 1) {
                    continue;
                }

                $step = (int)$stepRaw;
            }

            $rangeStart = $min;
            $rangeEnd = $max;

            if ($part !== '*' && $part !== '') {
                if (str_contains($part, '-')) {
                    [$rangeStartRaw, $rangeEndRaw] = explode('-', $part, 2);

                    if (!ctype_digit($rangeStartRaw) || !ctype_digit($rangeEndRaw)) {
                        continue;
                    }

                    $rangeStart = (int)$rangeStartRaw;
                    $rangeEnd = (int)$rangeEndRaw;
                } elseif (ctype_digit($part)) {
                    $rangeStart = $rangeEnd = (int)$part;
                } else {
                    continue;
                }
            }

            if ($value < $rangeStart || $value > $rangeEnd) {
                continue;
            }

            if ($step === 1 || $rangeStart === $rangeEnd) {
                return true;
            }

            if (($value - $rangeStart) % $step === 0) {
                return true;
            }
        }

        return false;
    }
}
