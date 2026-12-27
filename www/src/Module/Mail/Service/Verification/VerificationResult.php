<?php

declare(strict_types=1);

namespace App\Module\Mail\Service\Verification;

/**
 * Tek bir doğrulama testinin standart sonucu.
 *
 * Her test aynı şekli üretir; UI tutarlı bir status pill, somut check listesi
 * ve (başarısızsa) troubleshooting bloğu çizebilir.
 */
class VerificationResult
{
    public const STATUS_NOT_TESTED = 'not_tested';
    public const STATUS_TESTING = 'testing';
    public const STATUS_VERIFIED = 'verified';
    public const STATUS_FAILED = 'failed';
    public const STATUS_WARNING = 'warning';

    private string $status;
    private string $title;
    private string $message;
    private array $checks;
    private ?string $problem = null;
    private ?string $expected = null;
    private ?string $current = null;
    private ?string $howToFix = null;
    private string $checkedAt;

    public function __construct(string $status, string $title, string $message = '', array $checks = [])
    {
        $this->status = $status;
        $this->title = $title;
        $this->message = $message;
        $this->checks = $checks;
        $this->checkedAt = date('c');
    }

    public function status(): string
    {
        return $this->status;
    }

    public function title(): string
    {
        return $this->title;
    }

    public function message(): string
    {
        return $this->message;
    }

    public function checks(): array
    {
        return $this->checks;
    }

    public function addCheck(string $label, bool $ok, string $info = ''): self
    {
        $this->checks[] = [
            'label' => $label,
            'ok' => $ok,
            'info' => $info,
        ];

        return $this;
    }

    public function problem(?string $problem): self
    {
        $this->problem = $problem;

        return $this;
    }

    public function expected(?string $expected): self
    {
        $this->expected = $expected;

        return $this;
    }

    public function current(?string $current): self
    {
        $this->current = $current;

        return $this;
    }

    public function howToFix(?string $howToFix): self
    {
        $this->howToFix = $howToFix;

        return $this;
    }

    public static function verified(string $title, array $checks = [], string $message = ''): self
    {
        return new self(self::STATUS_VERIFIED, $title, $message, $checks);
    }

    public static function failed(string $title, string $problem, string $expected = '', string $current = '', string $howToFix = '', array $checks = []): self
    {
        $result = new self(self::STATUS_FAILED, $title, '', $checks);
        $result->problem($problem);
        $result->expected($expected);
        $result->current($current);
        $result->howToFix($howToFix);

        return $result;
    }

    public static function warning(string $title, string $problem, string $howToFix = '', array $checks = []): self
    {
        $result = new self(self::STATUS_WARNING, $title, '', $checks);
        $result->problem($problem);
        $result->howToFix($howToFix);

        return $result;
    }

    public function toArray(): array
    {
        return [
            'status' => $this->status,
            'title' => $this->title,
            'message' => $this->message,
            'checks' => $this->checks,
            'problem' => $this->problem,
            'expected' => $this->expected,
            'current' => $this->current,
            'how_to_fix' => $this->howToFix,
            'checked_at' => $this->checkedAt,
        ];
    }
}
