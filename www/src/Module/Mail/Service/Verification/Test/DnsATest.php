<?php

declare(strict_types=1);

namespace App\Module\Mail\Service\Verification\Test;

use App\Module\Mail\Service\Verification\DnsResolver;
use App\Module\Mail\Service\Verification\MailVerificationTest;
use App\Module\Mail\Service\Verification\VerificationContext;
use App\Module\Mail\Service\Verification\VerificationResult;

class DnsATest implements MailVerificationTest
{
    public function __construct(
        private readonly DnsResolver $resolver,
    ) {
    }

    public function key(): string
    {
        return 'dns-a';
    }

    public function title(): string
    {
        return 'A Record';
    }

    public function run(VerificationContext $context): VerificationResult
    {
        $host = $context->mailHostLabel();
        $expectedIp = $context->serverIpv4();
        $records = $this->resolver->aRecords($host);

        if ([] === $records) {
            return VerificationResult::failed(
                'A kaydı bulunamadı',
                sprintf('%s için A kaydı DNS\'te çözümlenemedi.', $host),
                sprintf('DNS sağlayıcınızda host %s, value %s olan bir A kaydı bulunmalıdır.', $host, $expectedIp),
                'DNS resolver A kaydı döndürmedi.',
                sprintf('DNS sağlayıcınızda A kaydını ekleyin (host: %s, value: %s) ve yeniden test edin.', $host, $expectedIp)
            );
        }

        if (!in_array($expectedIp, $records, true)) {
            return VerificationResult::failed(
                'A kaydı uyuşmuyor',
                sprintf('%s için A kaydı bu sunucuyu göstermiyor.', $host),
                sprintf('A kaydı → %s', $expectedIp),
                implode(', ', $records),
                sprintf('DNS sağlayıcınızda A kaydını %s adresine güncelleyin.', $expectedIp)
            );
        }

        return VerificationResult::verified(
            'A Kaydı Doğrulandı',
            [
                ['label' => 'DNS kaydı mevcut', 'ok' => true, 'info' => $host],
                ['label' => 'Hostname çözümleniyor', 'ok' => true, 'info' => implode(', ', $records)],
                ['label' => 'Çözümlenen IP sunucuyla eşleşiyor', 'ok' => true, 'info' => $expectedIp],
            ]
        );
    }
}
