<?php

declare(strict_types=1);

namespace App\Module\Mail\Service\Verification\Test;

use App\Module\Mail\Service\Verification\DnsResolver;
use App\Module\Mail\Service\Verification\MailVerificationTest;
use App\Module\Mail\Service\Verification\VerificationContext;
use App\Module\Mail\Service\Verification\VerificationResult;

class DnsSpfTest implements MailVerificationTest
{
    public function __construct(
        private readonly DnsResolver $resolver,
    ) {
    }

    public function key(): string
    {
        return 'dns-spf';
    }

    public function title(): string
    {
        return 'SPF Record';
    }

    public function run(VerificationContext $context): VerificationResult
    {
        $domain = $context->domain();
        $serverIp = $context->serverIpv4();
        $records = $this->resolver->txt($domain);

        $spfRecords = [];

        foreach ($records as $record) {
            if (0 === strncasecmp(ltrim($record), 'v=spf1', 6)) {
                $spfRecords[] = $record;
            }
        }

        if (count($spfRecords) > 1) {
            return VerificationResult::failed(
                'Birden fazla SPF kaydı bulundu',
                sprintf('RFC 7208 domain başına tam bir SPF kaydı gerektirir. %d adet bulundu.', count($spfRecords)),
                'v=spf1 ile başlayan tek bir TXT kaydı',
                implode("\n", $spfRecords),
                'Yalnızca bir v=spf1 kaydı kalacak şekilde DNS sağlayıcınızdan yinelenen SPF kayıtlarını kaldırın.'
            );
        }

        if ([] === $spfRecords) {
            return VerificationResult::failed(
                'SPF kaydı bulunamadı',
                sprintf('%s apex\'inde SPF kaydı bulunamadı.', $domain),
                'v=spf1 ile başlayan tek bir TXT kaydı olmalıdır (örn. v=spf1 mx ~all).',
                'DNS resolver v=spf1 kaydı döndürmedi.',
                'DNS sağlayıcınızda şu değerde bir TXT kaydı ekleyin: v=spf1 mx ~all'
            );
        }

        $spf = trim($spfRecords[0]);
        $allQualifier = '';

        if (preg_match('/\s([+\-?~]all)(?:\s|$)/i', $spf, $qualifierMatch)) {
            $allQualifier = strtolower($qualifierMatch[1]);
        }

        $checks = [
            ['label' => 'SPF kaydı mevcut', 'ok' => true, 'info' => $spf],
            ['label' => 'Sözdizimi v=spf1 ile başlıyor', 'ok' => true],
            ['label' => 'Geçerli qualifier ile bitiyor', 'ok' => '' !== $allQualifier, 'info' => '' !== $allQualifier ? $allQualifier : 'all mekanizması yok'],
        ];

        $lower = strtolower($spf);
        $authorizes = false;
        $details = [];

        if (false !== strpos($lower, 'mx')) {
            $authorizes = true;
            $details[] = 'mx';
        }

        if (false !== strpos($lower, ' a')) {
            $authorizes = true;
            $details[] = 'a';
        }

        if (false !== strpos($lower, 'ip4:' . $serverIp)) {
            $authorizes = true;
            $details[] = 'ip4:' . $serverIp;
        }

        if (false !== strpos($lower, 'a:' . $context->mailHostname())) {
            $authorizes = true;
            $details[] = 'a:' . $context->mailHostname();
        }

        $checks[] = [
            'label' => 'Bu mail sunucusunu yetkilendiriyor',
            'ok' => $authorizes,
            'info' => $authorizes ? ('mekanizmalar: ' . implode(', ', array_unique($details))) : 'bu sunucuya referans veren mekanizma yok',
        ];

        if (false === strpos($lower, 'redirect=') && false === strpos($lower, 'include:')) {
            if (!$authorizes) {
                return VerificationResult::failed(
                    'SPF bu mail sunucusunu yetkilendirmiyor',
                    'SPF kaydı mevcut ama bu sunucuyu yetkilendiren bir mekanizma (mx / a / ip4) içermiyor.',
                    'örn. v=spf1 mx ~all veya v=spf1 ip4:' . $serverIp . ' ~all',
                    $spf,
                    sprintf('DNS sağlayıcınızda SPF kaydına mx, a veya ip4:%s ekleyin.', $serverIp)
                );
            }
        } elseif (!$authorizes && false === strpos($lower, 'redirect=')) {
            $checks[3]['ok'] = false;
        }

        if ('+all' === $allQualifier) {
            return VerificationResult::warning(
                'SPF +all kullanıyor (aşırı izinli)',
                '+all qualifier\'ı herhangi bir IP\'nin bu domain adına posta gönderebileceği anlamına gelir. Bu nadiren kasıtlıdır ve sahte postanın SPF kontrolünü geçmesine yol açar.',
                'DNS sağlayıcınızda +all yerine ~all (softfail) veya -all (hardfail) kullanın.',
                $checks
            );
        }

        return VerificationResult::verified('SPF Kaydı Doğrulandı', $checks);
    }
}
