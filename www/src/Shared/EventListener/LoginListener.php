<?php

declare(strict_types=1);

namespace App\Shared\EventListener;

use App\Module\Panel\Service\EventQueue;
use Symfony\Component\Security\Http\Event\InteractiveLoginEvent;

/**
 * login audit event'i + MFA oturum işareti.
 */
class LoginListener
{
    public function onSecurityInteractiveLogin(InteractiveLoginEvent $event): void
    {
        $user = $event->getAuthenticationToken()->getUser();
        $request = $event->getRequest();

        EventQueue::addEvent(EventQueue::EVENT_USER_LOGIN, $user, [], $request);

        $session = $request->getSession();

        if (method_exists($user, 'mfaEnabled') && $user->mfaEnabled()) {
            $session->set('mfaAuthenticated', false);

            return;
        }

        $session->remove('mfaAuthenticated');
    }
}