<?php

declare(strict_types=1);

namespace App\Module\Panel\Service;

use App\Module\Panel\Entity\ApiToken;
use App\Module\Panel\Entity\User;
use App\Shared\Database\Uuid;
use App\Shared\Service\Crypto;
use Doctrine\ORM\EntityManagerInterface;

final class Tokens
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    /** @param list<string>|null $scopes */
    public function create(User $user, string $description, string $days = '0', ?array $scopes = null): string
    {
        $description = trim($description);
        if ($description === '' || mb_strlen($description) > 128) {
            throw new \InvalidArgumentException('Description must contain 1 to 128 characters.');
        }
        if (!preg_match('/^(0|[1-9][0-9]{0,3})$/D', $days) || (int) $days > 3650) {
            throw new \InvalidArgumentException('Expiration must be between 0 and 3650 days.');
        }
        $expiresAt = $days === '0' ? null : new \DateTime("+$days days");
        $plainToken = 'panelix_'.bin2hex(random_bytes(32));

        $apiToken = new ApiToken();
        $apiToken->setToken(self::hash($plainToken));
        if (empty($_ENV['APP_SECRET'])) {
            throw new \LogicException('APP_SECRET is required.');
        }
        $apiToken->storeCopy(substr($plainToken, 0, 14), Crypto::encrypt($plainToken));
        $apiToken->setDescription($description);
        $apiToken->setExpiresAt($expiresAt);
        $apiToken->setScopes($scopes);
        $apiToken->setUser($user);

        $this->entityManager->persist($apiToken);
        $this->entityManager->flush();

        return $plainToken;
    }

    public function copy(string $uuid, User $owner): ?string
    {
        $token = $this->find($uuid, $owner);
        if (!$token || !$token->encrypted() || $token->revoked()
            || ($token->expires() && $token->expires() <= new \DateTimeImmutable())) {
            return null;
        }

        try {
            $plain = Crypto::decrypt($token->encrypted());
        } catch (\Defuse\Crypto\Exception\WrongKeyOrModifiedCiphertextException) {
            return null;
        }

        return hash_equals((string) $token->token(), self::hash($plain)) ? $plain : null;
    }

    public function revoke(ApiToken $apiToken): void
    {
        $apiToken->revoke();
        $this->entityManager->flush();
    }

    public function list(): array
    {
        return $this->entityManager->getRepository(ApiToken::class)
            ->createQueryBuilder('token')
            ->leftJoin('token.user', 'owner')
            ->addSelect('owner')
            ->orderBy('token.createdAt', 'DESC')
            ->addOrderBy('token.id', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function forUser(User $user): array
    {
        $tokens = [];

        $owned = $this->entityManager->getRepository(ApiToken::class)
            ->findBy(['user' => $user], ['createdAt' => 'DESC', 'id' => 'DESC']);
        foreach ($owned as $token) {
            $tokens[] = [
                'uuid' => $token->uuid(),
                'prefix' => $token->prefix(),
                'description' => $token->description(),
                'userEmail' => $token->user()?->email(),
                'expiresAt' => $token->expires()?->format('c'),
                'lastUsedAt' => $token->lastUsed()?->format('c'),
                'createdAt' => $token->created()?->format('c'),
                'scopes' => $token->scopes(),
                'revoked' => $token->revoked(),
            ];
        }

        return $tokens;
    }

    public function find(string $uuid, ?User $owner = null): ?ApiToken
    {
        $uuid = Uuid::parse($uuid);
        if ($uuid === null) {
            return null;
        }

        $criteria = ['uuid' => $uuid];
        if ($owner !== null) {
            $criteria['user'] = $owner;
        }

        return $this->entityManager->getRepository(ApiToken::class)->findOneBy($criteria);
    }

    public static function hash(string $plainToken): string
    {
        return hash('sha256', $plainToken);
    }
}
