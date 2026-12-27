<?php

declare(strict_types=1);

namespace App\Shared\Security;

use App\Module\Panel\Entity\Config;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class PanelAccess
{
    public const KEY = 'panel_web_access';
    public const DEFAULTS = ['restricted' => false, 'networks' => [], 'idle' => 14400, 'attempts' => 5];
    public const PERIODS = [14400 => '4 saat', 86400 => '1 gün', 604800 => '7 gün'];

    public function __construct(private EntityManagerInterface $em, private UrlGeneratorInterface $urls)
    {
    }

    public static function decode(?string $value): array
    {
        return $value === null ? self::DEFAULTS : json_decode($value, true, 8, JSON_THROW_ON_ERROR) + self::DEFAULTS;
    }

    public static function fromRequest(Request $request): array
    {
        $form = $request->request;
        $idle = $form->getInt('idle');
        $attempts = $form->getInt('attempts');
        if (!isset(self::PERIODS[$idle]) || $attempts < 1 || $attempts > 100) {
            throw new \InvalidArgumentException('Oturum süresi veya giriş denemesi limiti geçersiz.');
        }
        $networks = preg_split('/\s+/', trim($form->getString('networks')), -1, PREG_SPLIT_NO_EMPTY);
        if (count($networks) > 100) {
            throw new \InvalidArgumentException('En fazla 100 IP adresi veya ağ girebilirsiniz.');
        }
        foreach ($networks as $network) {
            [$ip, $mask] = array_pad(explode('/', $network, 2), 2, null);
            $bits = str_contains($ip, ':') ? 128 : 32;
            if (!filter_var($ip, FILTER_VALIDATE_IP)
                || ($mask !== null && (!preg_match('/^(0|[1-9]\d{0,2})$/D', $mask) || (int) $mask > $bits))) {
                throw new \InvalidArgumentException('Geçerli bir IPv4, IPv6 veya CIDR ağı girin.');
            }
        }
        $restricted = $form->getBoolean('restricted');
        if ($restricted && !IpUtils::checkIp((string) $request->getClientIp(), $networks)) {
            throw new \InvalidArgumentException('Erişiminizi korumak için geçerli IP adresinizi listeye ekleyin.');
        }

        return compact('restricted', 'networks', 'idle', 'attempts');
    }

    // Run after routing and before the session firewall restores the user's identity.
    #[AsEventListener(priority: 9)]
    public function onRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || str_starts_with($request->getPathInfo(), '/api/')
            || str_starts_with($request->getPathInfo(), '/webhook/') || $request->attributes->get('_route') === 'panelix_logout') {
            return;
        }
        $row = $this->em->getRepository(Config::class)->findOneBy(['configKey' => self::KEY]);
        $policy = self::decode($row?->configValue());
        if ($policy['restricted'] && !IpUtils::checkIp((string) $request->getClientIp(), $policy['networks'])) {
            throw new AccessDeniedHttpException();
        }
        $request->attributes->set('_panel_attempts', $policy['attempts']);
        if (!$request->hasPreviousSession()) {
            return;
        }

        $session = $request->getSession();
        $session->start();
        if (time() - $session->getMetadataBag()->getLastUsed() >= $policy['idle']) {
            $session->invalidate();
            $event->setResponse(new RedirectResponse($this->urls->generate('panelix_login')));
        }
    }
}
