<?php

declare(strict_types=1);

namespace App\Shared\Security\Authenticator;

use App\Module\Panel\Entity\ApiToken;
use App\Module\Panel\Service\Tokens;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * API token kimlik doğrulama — X-API-KEY header ile.
 */
final class ApiTokenAuthenticator extends AbstractAuthenticator
{
    public function __construct(
        private readonly TranslatorInterface $translator,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function supports(Request $request): ?bool
    {
        return $request->headers->has('X-API-KEY');
    }

    public function authenticate(Request $request): Passport
    {
        $apiToken = $request->headers->get('X-API-KEY');

        if (null === $apiToken) {
            throw new CustomUserMessageAuthenticationException('API anahtarı belirtilmedi');
        }

        // Token DB'de SHA-256 olarak saklanır (Tokens::create üretir)
        $token = $this->entityManager
            ->getRepository(ApiToken::class)
            ->findOneBy(['token' => Tokens::hash($apiToken)]);

        if (!$token) {
            throw new CustomUserMessageAuthenticationException('Geçersiz API anahtarı');
        }

        if ($token->expires() !== null && $token->expires() <= new \DateTime()) {
            throw new CustomUserMessageAuthenticationException('API anahtarının süresi doldu');
        }

        if ($token->revoked()) {
            throw new CustomUserMessageAuthenticationException('API anahtarı iptal edildi');
        }

        if (!$token->user() || !$token->user()->enabled()) {
            throw new CustomUserMessageAuthenticationException('Kullanıcı devre dışı');
        }

        $token->setLastUsedAt(new \DateTime());
        $this->entityManager->flush();

        $request->attributes->set('api_scopes', $token->scopes());
        $user = $token->user();

        return new SelfValidatingPassport(new UserBadge($user->getUserIdentifier(), static fn () => $user));
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        return null;
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): ?Response
    {
        return new JsonResponse(['error' => $this->translator->trans($exception->getMessageKey(), $exception->getMessageData())], 401);
    }
}
