<?php

declare(strict_types=1);

namespace App\Shared\Security\Authenticator;

use Doctrine\ORM\EntityManagerInterface;
use App\Module\Panel\Entity\AccessCode;
use App\Module\Panel\Entity\User;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;

/**
 * Otomatik giriş — tek kullanımlık kod ile (kurulum sonrası panoya yönlendirme vb.).
 */
class AutoLoginAuthenticator extends AbstractAuthenticator
{
    private $entityManager;

    public function __construct(EntityManagerInterface $entityManager)
    {
        $this->entityManager = $entityManager;
    }

    public function supports(Request $request): ?bool
    {
        return $request->attributes->get('_route') === 'panelix_autologin'
            && $request->isMethod('POST');
    }

    public function authenticate(Request $request): Passport
    {
        $entry = $this->entityManager->find(AccessCode::class, hash('sha256', $request->request->getString('token')));
        if (!$entry || $entry->purpose !== 'autologin' || $entry->expires <= time()
            || !preg_match('/^panel:(\d+)$/D', $entry->subject, $matches)) {
            throw new BadCredentialsException();
        }
        $user = $this->entityManager->find(User::class, (int) $matches[1]);
        if (!$user?->enabled() || $user->mfaEnabled()
            || !hash_equals($entry->credential, hash('sha256', $user->email().':'.$user->getPassword()))
            || $this->entityManager->getConnection()->delete('access_code', ['digest' => $entry->digest, 'purpose' => 'autologin']) !== 1) {
            throw new BadCredentialsException();
        }

        return new SelfValidatingPassport(new UserBadge($user->getUserIdentifier(), function () use ($user) {
            return $user;
        }));
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        return new JsonResponse(['status' => 'ok']);
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): ?Response
    {
        return new JsonResponse(['error' => 'autologin failed'], 401);
    }
}