<?php

declare(strict_types=1);

namespace App\Module\Mail\Service\Verification;

/**
 * Her doğrulama testinin uyguladığı sözleşme.
 *
 * Test VerificationContext alır (domain, mail hostname, sunucu adresleri,
 * opsiyonel send/receive adresleri) ve VerificationResult döndürür.
 */
interface MailVerificationTest
{
    public function key(): string;

    public function title(): string;

    public function run(VerificationContext $context): VerificationResult;
}
