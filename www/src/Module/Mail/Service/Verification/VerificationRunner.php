<?php

declare(strict_types=1);

namespace App\Module\Mail\Service\Verification;

/**
 * Doğrulama testleri için registry ve dispatcher.
 *
 * Her test açıkça enjekte edilir (Symfony autowiring her argümanı tip ile
 * çözümler — ek servis yapılandırması gerekmez). Yalnızca kayıtlı test
 * key'leri çalıştırılabilir; bu, controller whitelist'inin üzerine
 * defense-in-depth önlemidir.
 */
class VerificationRunner
{
    /** @var array<string, MailVerificationTest> */
    private array $tests = [];

    public function __construct(
        Test\DnsATest $dnsATest,
        Test\DnsAaaaTest $dnsAaaaTest,
        Test\DnsMxTest $dnsMxTest,
        Test\DnsSpfTest $dnsSpfTest,
        Test\DnsDkimTest $dnsDkimTest,
        Test\DnsDmarcTest $dnsDmarcTest,
        Test\DnsPtrTest $dnsPtrTest,
        Test\PortSmtpTest $portSmtpTest,
        Test\PortSubmissionTest $portSubmissionTest,
        Test\PortImapsTest $portImapsTest
    ) {
        foreach (func_get_args() as $test) {
            $this->tests[$test->key()] = $test;
        }
    }

    /**
     * @return string[] kullanılabilir test key'lerinin listesi
     */
    public function keys(): array
    {
        return array_keys($this->tests);
    }

    public function has(string $key): bool
    {
        return isset($this->tests[$key]);
    }

    /**
     * Verilen testi çalıştırır ve HER ZAMAN VerificationResult döndürür.
     * Test exception fırlatsa bile sonuç Failed olur; AJAX endpoint hiçbir
     * zaman 5xx üretmez.
     */
    public function run(string $key, VerificationContext $context): VerificationResult
    {
        if (!isset($this->tests[$key])) {
            return VerificationResult::failed(
                'Bilinmeyen doğrulama testi',
                sprintf('"%s" doğrulama testi kayıtlı değil.', $key),
                'Kayıtlı bir test key\'i',
                $key,
                'Testi Setup & Verification ekranından çalıştırın.'
            );
        }

        try {
            return $this->tests[$key]->run($context);
        } catch (\Throwable $e) {
            return VerificationResult::failed(
                'Test beklenmedik şekilde başarısız oldu',
                sprintf('"%s" testi bir exception fırlattı: %s', $key, $e->getMessage()),
                'Temiz bir test çalıştırması',
                $e->getMessage(),
                'Sunucu loglarını kontrol edip testi yeniden deneyin.'
            );
        }
    }

    /**
     * Kayıtlı tüm testleri sırayla çalıştırır — "Test all" akışı için.
     * [key => VerificationResult] map'i döndürür.
     */
    public function runAll(VerificationContext $context): array
    {
        $results = [];

        foreach ($this->tests as $key => $test) {
            $results[$key] = $this->run($key, $context);
        }

        return $results;
    }
}
