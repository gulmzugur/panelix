<?php

declare(strict_types=1);

namespace App\Module\Mail\Service\Verification\Test;

use App\Module\Mail\Service\Verification\DnsResolver;
use App\Module\Mail\Service\Verification\MailVerificationTest;
use App\Module\Mail\Service\Verification\VerificationContext;
use App\Module\Mail\Service\Verification\VerificationResult;

class DnsAaaaTest implements MailVerificationTest
{
    public function __construct(
        private readonly DnsResolver $resolver,
    ) {
    }

    public function key(): string
    {
        return 'dns-aaaa';
    }

    public function title(): string
    {
        return 'AAAA Record';
    }

    public function run(VerificationContext $context): VerificationResult
    {
        $host = $context->mailHostLabel();
        $expectedIp = $context->serverIpv6();
        $records = $this->resolver->aaaaRecords($host);

        if ([] === $records) {
            if ('' === $expectedIp) {
                return VerificationResult::verified(
                    'AAAA kaydı gerekli değil',
                    [['label' => 'Sunucuda genel IPv6 adresi yok', 'ok' => true, 'info' => 'AAAA kaydı opsiyoneldir.']]
                );
            }

            return VerificationResult::failed(
                'AAAA kaydı bulunamadı',
                sprintf('%s için AAAA kaydı DNS\'te çözümlenemedi.', $host),
                sprintf('DNS sağlayıcınızda host %s, value %s olan bir AAAA kaydı bulunmalıdır.', $host, $expectedIp),
                'DNS resolver AAAA kaydı döndürmedi.',
                sprintf('DNS sağlayıcınızda AAAA kaydını ekleyin (host: %s, value: %s) ve yeniden test edin.', $host, $expectedIp)
            );
        }

        if ('' !== $expectedIp && !in_array($expectedIp, $records, true)) {
            return VerificationResult::warning(
                'AAAA kaydı uyuşmuyor',
                sprintf('%s için AAAA kaydı sunucunun IPv6 adresiyle eşleşmiyor.', $host),
                'AAAA kaydını DNS sağlayıcınızda güncelleyin ya da geçerli bir değerse olduğu gibi kabul edin.',
                [
                    ['label' => 'DNS AAAA bulundu', 'ok' => true, 'info' => implode(', ', $records)],
                    ['label' => 'Beklenen sunucu IPv6 ile eşleşiyor', 'ok' => false, 'info' => $expectedIp],
                ]
            );
        }

        return VerificationResult::verified(
            'AAAA Kaydı Doğrulandı',
            [
                ['label' => 'DNS AAAA kaydı mevcut', 'ok' => true, 'info' => $host],
                ['label' => 'Hostname çözümleniyor', 'ok' => true, 'info' => implode(', ', $records)],
            ]
        );
    }
}
