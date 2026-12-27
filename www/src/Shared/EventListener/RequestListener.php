<?php

declare(strict_types=1);

namespace App\Shared\EventListener;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * MFA doğrulama oturumu kontrolü.
 */
class RequestListener implements EventSubscriberInterface
{
    private const EXEMPT = ['panelix_login', 'panelix_mfa_setup', 'panelix_logout', '_wdt', '_profiler'];

    public function __construct(private readonly UrlGeneratorInterface $router)
    {
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        if (str_starts_with($request->getPathInfo(), '/api/')) {
            return;
        }
        $session = $request->getSession();
        $route = $request->attributes->get('_route');

        $mfaAuthenticated = $session->get('mfaAuthenticated');

        if (!in_array($route, self::EXEMPT, true) && false === $mfaAuthenticated) {
            $event->setResponse(new RedirectResponse($this->router->generate('panelix_mfa_setup')));
        }
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::REQUEST => [['onKernelRequest', 4]]];
    }
}
