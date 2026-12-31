<?php

declare(strict_types=1);

namespace App\Module\AiAssistant\Capability;

use App\Module\AiAssistant\Action\PanelActions;
use App\Module\AiAssistant\Capability\Diagnostics\SiteReview;
use App\Module\AiAssistant\Capability\Web\WebTarget;
use Symfony\Component\Security\Core\User\UserInterface;

final class LocalCommands
{
    public const LABELS = [
        'check' => 'Yayın kontrolü', 'apps' => 'Uygulama tanıma', 'incident' => 'Hata teşhisi',
        'deploy' => 'Dağıtım geçmişi', 'supervisor' => 'Süreç ayarları', 'backups' => 'Yedek durumu',
        'verify' => 'Yedeği doğrula',
    ];

    public static function run(string $draft, array $sites, UserInterface $user, PanelActions $actions, SiteReview $review): array
    {
        if (!preg_match('~^/([a-z]+)(?:\s+([a-z0-9.-]+))?$~iD', trim($draft), $command)) {
            throw new \DomainException('Yerel komutun yanına yalnızca alan adını yazın. Örneğin /check example.org');
        }

        $tool = strtolower($command[1]);
        if (!isset(self::LABELS[$tool])) {
            throw new \DomainException('Bilinmeyen inceleme. Yerel araçlar listesinden seçim yapın.');
        }
        $domain = $command[2] ?? '';
        if ($domain !== '' && $domain !== 'all' && !str_contains($domain, '.')) {
            throw new \DomainException('Tam alan adı belirtin veya site seçmek için komutu tek başına çalıştırın.');
        }
        if ($domain !== '' && $domain !== 'all' && !array_filter($sites, static fn ($site) => strcasecmp($site->getDomainName(), $domain) === 0)) {
            $child = WebTarget::requested($sites, $domain, '');
            if (!$child || strcasecmp($child->host(), $domain) !== 0) {
                throw new \DomainException('Bu alan adına erişilemiyor.');
            }
            if (!in_array($tool, WebTarget::CHILD_TOOLS, true)) {
                throw new \DomainException('Bu komut yalnızca ana site düzeyinde çalışır. Ana alan adını açıkça seçin.');
            }
        }
        if ($domain === 'all' && in_array($tool, ['verify', 'apps', 'incident', 'backups'], true)) {
            throw new \DomainException('Bu komut için tek bir site seçin.');
        }
        return $tool === 'verify'
            ? $actions->plan('[PANELIX:plan][{"op":"verify","name":"latest"}]', $domain, $sites, '', $user)
            : $review->resolve('[PANELIX:'.$tool.($domain === 'all' ? ':all' : '').']', $domain, $sites, '', $user);
    }
}
