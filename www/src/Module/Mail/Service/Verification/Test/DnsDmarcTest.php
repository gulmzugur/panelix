<?php

declare(strict_types=1);

namespace App\Module\Mail\Service\Verification\Test;

use App\Module\Mail\Service\Verification\DnsResolver;
use App\Module\Mail\Service\Verification\MailVerificationTest;
use App\Module\Mail\Service\Verification\VerificationContext;
use App\Module\Mail\Service\Verification\VerificationResult;

class DnsDmarcTest implements MailVerificationTest
{
    public function __construct(
        private readonly DnsResolver $resolver,
    ) {
    }

    public function key(): string
    {
        return 'dns-dmarc';
    }

    public function title(): string
    {
        return 'DMARC Record';
    }

    public function run(VerificationContext $context): VerificationResult
    {
        $host = '_dmarc.' . $context->domain();
        $records = $this->resolver->txt($host);

        if (count($records) > 1) {
            return VerificationResult::failed(
                'Birden fazla DMARC kaydı bulundu',
                sprintf('%s adresinde %d TXT kaydı bulundu. RFC 7489 tam olarak bir DMARC kaydı önerir.', $host, count($records)),
                sprintf('_dmarc.<domain> adresinde v=DMARC1 ile başlayan tek bir TXT kaydı'),
                implode("\n", $records),
                sprintf('%s adresinde yalnızca bir TXT kaydı kalacak şekilde DNS sağlayıcınızdan yinelenen DMARC kayıtlarını kaldırın.', $host)
            );
        }

        if ([] === $records) {
            return VerificationResult::failed(
                'DMARC kaydı bulunamadı',
                sprintf('%s adresinde TXT kaydı yok.', $host),
                sprintf('%s adresinde v=DMARC1 ve p= etiketiyle başlayan bir TXT kaydı.', $host),
                'DNS resolver TXT kaydı döndürmedi.',
                sprintf('DNS sağlayıcınızda DMARC TXT kaydını ekleyin (host: _dmarc, value: v=DMARC1; p=none; rua=mailto:postmaster@%s).', $context->domain())
            );
        }

        $record = trim($records[0]);
        $checks = [];

        $checks[] = ['label' => 'DMARC kaydı mevcut', 'ok' => true, 'info' => $record];

        $checks[] = [
            'label' => 'Sözdizimi v=DMARC1 ile başlıyor',
            'ok' => 0 === strncasecmp(ltrim($record), 'v=DMARC1', 8),
            'info' => 'etiket: v',
        ];

        $policy = '';

        if (preg_match('/\bp=([a-z]+)/i', $record, $m)) {
            $policy = strtolower($m[1]);
        }

        $checks[] = [
            'label' => 'Politika (p=) tanımlı',
            'ok' => '' !== $policy,
            'info' => '' !== $policy ? ('p=' . $policy) : 'p= etiketi yok',
        ];

        $validPolicies = ['none', 'quarantine', 'reject'];

        $checks[] = [
            'label' => 'Politika none/quarantine/reject değerlerinden biri',
            'ok' => in_array($policy, $validPolicies, true),
            'info' => in_array($policy, $validPolicies, true) ? '' : 'beklenmeyen politika değeri',
        ];

        $allOk = true;

        foreach ($checks as $c) {
            if (false === $c['ok']) {
                $allOk = false;
                break;
            }
        }

        if (!$allOk) {
            return VerificationResult::failed(
                'DMARC kaydında sorunlar var',
                sprintf('%s adresindeki DMARC kaydı RFC uyumlu değil.', $host),
                '_dmarc.<domain> adresinde v=DMARC1; p=<politika> ile başlayan bir TXT kaydı',
                $record,
                sprintf('DNS sağlayıcınızda DMARC kaydını v=DMARC1 ile başlayacak ve geçerli bir p= etiketi içerecek şekilde düzeltin. Bulunan: %s', $record)
            );
        }

        return VerificationResult::verified('DMARC Kaydı Doğrulandı', $checks);
    }
}
