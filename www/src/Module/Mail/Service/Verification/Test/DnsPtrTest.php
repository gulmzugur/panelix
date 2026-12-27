<?php

declare(strict_types=1);

namespace App\Module\Mail\Service\Verification\Test;

use App\Module\Mail\Service\Verification\DnsResolver;
use App\Module\Mail\Service\Verification\MailVerificationTest;
use App\Module\Mail\Service\Verification\VerificationContext;
use App\Module\Mail\Service\Verification\VerificationResult;

class DnsPtrTest implements MailVerificationTest
{
    public function __construct(
        private readonly DnsResolver $resolver,
    ) {
    }

    public function key(): string
    {
        return 'dns-ptr';
    }

    public function title(): string
    {
        return 'PTR / Reverse DNS';
    }

    public function run(VerificationContext $context): VerificationResult
    {
        $serverIp = $context->serverIpv4();
        $expectedHostname = $context->mailHostname();
        $reverse = $context->reverseDnsName();

        if ('' === $serverIp || '' === $reverse) {
            return VerificationResult::failed(
                'PTR test edilemedi',
                'Sunucunun IPv4 adresi alınamadığı için reverse DNS lookup yapılamadı.',
                'Geçerli bir genel IPv4 adresi ve reverse DNS eşlemesi.',
                $serverIp,
                'PTR kaydının test edilebilmesi için sunucunun genel IPv4 adresini yapılandırın.'
            );
        }

        $ptrs = $this->resolver->ptrRecords($reverse);

        if ([] === $ptrs) {
            return VerificationResult::failed(
                'PTR kaydı bulunamadı',
                sprintf('%s sunucu IP\'si için PTR kaydı bulunamadı.', $serverIp),
                sprintf('%s → %s eşlemesini yapan bir PTR kaydı.', $serverIp, $expectedHostname),
                'DNS resolver PTR kaydı döndürmedi.',
                sprintf('Bu kayıt sunucu/VPS sağlayıcınız tarafından yönetilir. Sağlayıcınızın panelinde reverse DNS\'i %s olarak ayarlayın.', $expectedHostname)
            );
        }

        $matchedHost = null;

        foreach ($ptrs as $ptr) {
            if (strcasecmp($ptr, $expectedHostname) === 0) {
                $matchedHost = $ptr;
                break;
            }
        }

        if (null === $matchedHost) {
            $forward = $this->resolver->resolveHostname($ptrs[0]);
            $forwardOk = null !== $forward && $forward === $serverIp;

            if ($forwardOk) {
                return VerificationResult::warning(
                    'PTR hedefi beklenen hostname ile eşleşmiyor',
                    sprintf('%s için PTR %s adresini gösteriyor (sunucuya forward-confirm oluyor) ama beklenen mail hostname\'i %s.', $serverIp, $ptrs[0], $expectedHostname),
                    'Sağlayıcınızda PTR kaydını beklenen mail hostname\'ine güncelleyin.',
                    [
                        ['label' => 'PTR kaydı bulundu', 'ok' => true, 'info' => $ptrs[0]],
                        ['label' => 'Forward DNS sunucu IP ile eşleşiyor', 'ok' => true],
                        ['label' => 'Beklenen hostname ile eşleşiyor', 'ok' => false, 'info' => $expectedHostname],
                    ]
                );
            }

            return VerificationResult::failed(
                'PTR kaydı uyuşmuyor',
                sprintf('%s için PTR, bu sunucuya forward-confirm olan bir hostname\'i göstermiyor.', $serverIp),
                $expectedHostname,
                implode(', ', $ptrs),
                sprintf('Sunucu/VPS sağlayıcınızda PTR kaydını %s adresine güncelleyin.', $expectedHostname)
            );
        }

        return VerificationResult::verified(
            'PTR Kaydı Doğrulandı',
            [
                ['label' => 'PTR kaydı bulundu', 'ok' => true, 'info' => $matchedHost],
                ['label' => 'PTR → ' . $expectedHostname, 'ok' => true],
                ['label' => 'Forward DNS sunucu IP ile eşleşiyor', 'ok' => true, 'info' => $serverIp],
            ]
        );
    }
}
