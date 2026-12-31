<?php

declare(strict_types=1);

namespace App\Shared\Security;

use App\Module\Account\Entity\AccountUser;
use App\Module\Account\Service\Accounts;
use App\Module\Panel\Entity\User;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * Hesap ve site sahipliğini denetler, doğrulanan kayıtları isteğe ekler.
 */
final class AccountAccessSubscriber implements EventSubscriberInterface
{
    /**
     * Herkese açık oturumlu sayfalar (hesap kapsamı dışı).
     */
    private const GLOBAL_ALLOWED_ROUTES = [
        'panelix_dashboard',
        'panelix_assistant',
        'panelix_assistant_settings',
        'panelix_search',
        'panelix_preferences',
        'panelix_profile',
        'panelix_logout',
        'panelix_mfa_setup',
        'panelix_locale_change',
    ];

    /**
     * ROLE_USER panel kullanıcısının ek görebildiği sayfalar (viewer).
     */
    private const PANEL_USER_ALLOWED_ROUTES = [
        'panelix_monitoring_speedtest',
    ];

    public function __construct(
        private readonly TokenStorageInterface $tokenStorage,
        private readonly Accounts $accounts,
        private readonly AccountPolicy $policy,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::CONTROLLER => ['onKernelController', 0],
            KernelEvents::EXCEPTION => ['onInvalidCsrf', 128],
        ];
    }

    public function onInvalidCsrf(\Symfony\Component\HttpKernel\Event\ExceptionEvent $event): void
    {
        if ($event->getThrowable() instanceof \Symfony\Component\Security\Core\Exception\InvalidCsrfTokenException
            && $this->tokenStorage->getToken()?->getUser()
            && str_starts_with((string) $event->getRequest()->attributes->get('_route'), 'panelix_')) {
            $event->setThrowable(new \Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException());
        }
    }

    public function onKernelController(ControllerEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $token = $this->tokenStorage->getToken();

        if ($token === null) {
            return;
        }

        $user = $token->getUser();

        $request = $event->getRequest();

        if ($user instanceof AccountUser) {
            $this->enforceAccountScope($request, $user);
        } elseif ($user instanceof User) {
            $this->enforcePanelRole($request, $user);
        }

        $attributes = $request->attributes;
        if ($attributes->get('_scope') === 'domain') {
            $site = $this->accounts->findSite($attributes->getString('account'), $attributes->getString('domain'));
            $attributes->set('site', $site ?? throw new NotFoundHttpException());
        } elseif ($attributes->get('_scope') === 'account') {
            $owner = $user instanceof AccountUser ? $user->account() : $this->accounts->find($attributes->getString('account'));
            $attributes->set('owner', $owner ?? throw new NotFoundHttpException());
        }
    }

    private function enforceAccountScope(Request $request, AccountUser $user): void
    {
        $route = (string) $request->attributes->get('_route');
        if (in_array($route, self::GLOBAL_ALLOWED_ROUTES, true)) {
            return;
        }

        $scope = $request->attributes->get('_scope');
        if ($request->attributes->getBoolean('_admin') || !in_array($scope, ['account', 'domain'], true)
            || strtolower($request->attributes->getString('account')) !== $user->account()?->uuid()) {
            throw new AccessDeniedException('Account users can only access their own account resources.');
        }

        if ($this->policy->permits($user, $route, $request->getMethod())) {
            return;
        }

        throw new AccessDeniedException(
            sprintf('Account role "%s" does not allow this operation.', $user->role())
        );
    }

    /**
     * Panel kullanıcısı: ROLE_USER (viewer) yalnızca allowlist; ADMIN/SUPER_ADMIN sınırsız.
     */
    private function enforcePanelRole(Request $request, User $user): void
    {
        $roles = $user->getRoles();

        if (in_array(User::ROLE_ADMIN, $roles, true) || in_array(User::ROLE_SUPER_ADMIN, $roles, true)) {
            return;
        }

        $route = (string) $request->attributes->get('_route');

        if (in_array($route, self::GLOBAL_ALLOWED_ROUTES, true) || in_array($route, self::PANEL_USER_ALLOWED_ROUTES, true)) {
            return;
        }

        throw new AccessDeniedException('This area requires an administrator role.');
    }
}
