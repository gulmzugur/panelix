<?php

declare(strict_types=1);

namespace App\Module\Mail\Service\Verification\Test;

use App\Module\Mail\Service\Verification\DnsResolver;
use App\Module\Mail\Service\Verification\MailVerificationTest;
use App\Module\Mail\Service\Verification\VerificationContext;
use App\Module\Mail\Service\Verification\VerificationResult;

class DnsMxTest implements MailVerificationTest
{
    public function __construct(
        private readonly DnsResolver $resolver,
    ) {
    }

    public function key(): string
    {
        return 'dns-mx';
    }

    public function title(): string
    {
        return 'MX Record';
    }

    public function run(VerificationContext $context): VerificationResult
    {
        $domain = $context->domain();
        $expectedTarget = $context->mailHostname();
        $expectedPriority = 10;

        $records = $this->resolver->mxRecords($domain);

        if ([] === $records) {
            return VerificationResult::failed(
                'MX kaydı bulunamadı',
                sprintf('%s için MX kaydı bulunamadı.', $domain),
                sprintf('Bir MX kaydı olmalıdır: host @, value %s, priority %d.', $expectedTarget, $expectedPriority),
                'DNS resolver MX kaydı döndürmedi.',
                sprintf('DNS sağlayıcınızda MX kaydını ekleyin (host: @, value: %s, priority: %d) ve yeniden test edin.', $expectedTarget, $expectedPriority)
            );
        }

        $matched = null;

        foreach ($records as $r) {
            if (strcasecmp($r['target'], $expectedTarget) === 0) {
                $matched = $r;
                break;
            }
        }

        if (null === $matched) {
            $existing = array_map(function (array $r): string {
                return $r['pri'] . ' ' . $r['target'];
            }, $records);

            return VerificationResult::failed(
                'MX kaydı bu mail sunucusunu göstermiyor',
                sprintf('%s için mevcut MX kayıtları yapılandırılmış mail sunucusunu göstermiyor.', $domain),
                sprintf('%d %s', $expectedPriority, $expectedTarget),
                implode("\n", $existing),
                sprintf('DNS sağlayıcınızda MX kaydını %s adresine güncelleyin.', $expectedTarget)
            );
        }

        if ((int)$matched['pri'] !== $expectedPriority) {
            return VerificationResult::warning(
                'MX priority farkı var',
                sprintf('MX priority önerilen %d yerine %d.', $expectedPriority, (int)$matched['pri']),
                'Priority işlevseldir ama alışılmadık; DNS sağlayıcınızda priority\'yi ayarlamayı düşünün.'
            );
        }

        $ip = $this->resolver->resolveHostname($matched['target']);

        return VerificationResult::verified(
            'MX Kaydı Doğrulandı',
            [
                ['label' => 'MX kaydı mevcut', 'ok' => true, 'info' => $matched['pri'] . ' ' . $matched['target']],
                ['label' => 'Mail sunucusunu gösteriyor', 'ok' => true, 'info' => $expectedTarget],
                ['label' => 'Priority doğru', 'ok' => true, 'info' => (string)$matched['pri']],
                ['label' => 'MX hostname çözümleniyor', 'ok' => null !== $ip, 'info' => null !== $ip ? $ip : 'IP döndürülmedi'],
            ]
        );
    }
}
