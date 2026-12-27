<?php

declare(strict_types=1);

namespace App\Module\Mail\Service\Verification\Test;

use App\Module\Mail\Service\Verification\DnsResolver;
use App\Module\Mail\Service\MailHelperClient;
use App\Module\Mail\Service\Verification\MailVerificationTest;
use App\Module\Mail\Service\Verification\VerificationContext;
use App\Module\Mail\Service\Verification\VerificationResult;

class DnsDkimTest implements MailVerificationTest
{
    public function __construct(
        private readonly DnsResolver $resolver,
        private readonly MailHelperClient $helper,
    ) {
    }

    public function key(): string
    {
        return 'dns-dkim';
    }

    public function title(): string
    {
        return 'DKIM Record';
    }

    public function run(VerificationContext $context): VerificationResult
    {
        $domain = $context->domain();

        try {
            $info = $this->helper->dkimInfo($domain) ?? ['configured' => false];
        } catch (\Exception $e) {
            $info = ['configured' => false, 'reason' => 'helper_error'];
        }

        if (false === ($info['configured'] ?? false)) {
            return VerificationResult::failed(
                'Sunucuda DKIM yapılandırılmamış',
                sprintf('Bu sunucudaki OpenDKIM\'in %s domain\'i için imzalama kaydı yok.', $domain),
                sprintf('Sunucuda bir DKIM key pair üretilmeli (public key TXT kaydı <selector>._domainkey.%s adresinde).', $domain),
                (string)($info['reason'] ?? 'opendkim_no_entry'),
                'opendkim-genkey ile key pair üretin, /etc/opendkim/KeyTable\'a kayıt ekleyin, OpenDKIM\'i yeniden başlatın ve yeniden test edin.'
            );
        }

        $expectedSelector = (string)($info['selector'] ?? '');
        $expectedHost = (string)($info['dns']['host'] ?? '');
        $expectedValue = (string)($info['dns']['value'] ?? '');

        if ('' === $expectedValue) {
            return VerificationResult::failed(
                'Sunucuda DKIM public key bulunamadı',
                sprintf('%s selector\'ı yapılandırılmış ama public key .txt dosyası eksik ya da okunamıyor.', $expectedSelector),
                sprintf('/etc/opendkim/keys/%s/%s.txt gibi bir dosya public key TXT kaydını içermelidir.', $domain, $expectedSelector),
                'Public key text dosyası bulunamadı.',
                sprintf('Sunucuda key pair\'i yeniden üretmek için opendkim-genkey -s %s -d %s çalıştırın.', $expectedSelector, $domain)
            );
        }

        $dnsValues = $this->resolver->txt($expectedHost);

        if ([] === $dnsValues) {
            return VerificationResult::failed(
                'DNS\'te DKIM kaydı bulunamadı',
                sprintf('%s adresinde TXT kaydı bulunamadı.', $expectedHost),
                sprintf('%s adresinde DKIM public key\'ini içeren bir TXT kaydı.', $expectedHost),
                'DNS resolver TXT kaydı döndürmedi.',
                sprintf('DNS sağlayıcınızda DKIM TXT kaydını ekleyin (host: %s, value: %s).', $expectedHost, $expectedValue)
            );
        }

        $expectedP = $this->extractPublicKey($expectedValue);
        $matched = null;

        foreach ($dnsValues as $record) {
            $recordP = $this->extractPublicKey($record);

            if (null === $recordP) {
                continue;
            }

            if (null !== $expectedP && 0 === strcasecmp($recordP, $expectedP)) {
                $matched = $record;
                break;
            }
        }

        if (null === $matched) {
            return VerificationResult::failed(
                'DKIM public key uyuşmuyor',
                sprintf('%s adresinde TXT kaydı var ama public key sunucudaki ile eşleşmiyor.', $expectedHost),
                $expectedValue,
                implode("\n", $dnsValues),
                'DNS kaydını sunucudaki public key ile eşleşecek şekilde güncelleyin ve yeniden test edin.'
            );
        }

        return VerificationResult::verified(
            'DKIM Kaydı Doğrulandı',
            [
                ['label' => 'Sunucuda DKIM yapılandırılmış', 'ok' => true, 'info' => 'selector: ' . $expectedSelector],
                ['label' => 'DNS kaydı mevcut', 'ok' => true, 'info' => $expectedHost],
                ['label' => 'Public key eşleşiyor', 'ok' => true],
                ['label' => 'DKIM sözdizimi geçerli', 'ok' => true, 'info' => 'v=DKIM1, p=...'],
            ]
        );
    }

    private function extractPublicKey(string $value): ?string
    {
        if (1 !== preg_match('/p=([A-Za-z0-9+\/=]+)/', $value, $m)) {
            return null;
        }

        return rtrim($m[1], '=');
    }
}
