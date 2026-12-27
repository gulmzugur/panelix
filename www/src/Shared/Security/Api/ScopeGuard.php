<?php

declare(strict_types=1);

namespace App\Shared\Security\Api;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\KernelEvents;

final class ScopeGuard implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::CONTROLLER => ['onKernelController', 8]];
    }

    public function onKernelController(ControllerEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || !$request->attributes->has('api_scopes')) {
            return;
        }

        // Symfony lists class attributes before method attributes.
        $attributes = $event->getAttributes(Scope::class);
        $required = $attributes ? end($attributes)->scope : ($request->isMethodSafe() ? 'read' : 'write');
        if (!Scope::allows($request->attributes->get('api_scopes'), $required)) {
            throw new AccessDeniedHttpException(sprintf('API token requires the "%s" scope.', $required));
        }
    }
}
