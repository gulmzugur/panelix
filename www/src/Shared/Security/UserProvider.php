<?php

declare(strict_types=1);

namespace App\Shared\Security;

use App\Module\Account\Entity\AccountUser;
use App\Module\Panel\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;

final class UserProvider implements UserProviderInterface
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    public function refreshUser(UserInterface $user): UserInterface
    {
        if (!$user instanceof User && !$user instanceof AccountUser) {
            throw new UnsupportedUserException(sprintf('Invalid user class "%s".', $user::class));
        }

        // E-posta değişebilir veya başka bir kullanıcıya atanabilir.
        $class = $user instanceof AccountUser ? AccountUser::class : User::class;
        $query = $this->entityManager->getRepository($class)->createQueryBuilder('principal')
            ->where('principal.uuid = :uuid')
            ->setParameter('uuid', $user->uuid());
        if ($user instanceof AccountUser) {
            $query->join('principal.account', 'owner')->addSelect('owner');
        }

        $current = $query->getQuery()->getOneOrNullResult();
        if (!$current?->enabled()) {
            throw $this->missing($user->getUserIdentifier());
        }

        return $current;
    }

    public function supportsClass(string $class): bool
    {
        return is_a($class, User::class, true) || is_a($class, AccountUser::class, true);
    }

    public function loadUserByIdentifier(string $identifier): UserInterface
    {
        return $this->findUser($identifier) ?? throw $this->missing($identifier);
    }

    private function missing(string $identifier): UserNotFoundException
    {
        $exception = new UserNotFoundException();
        $exception->setUserIdentifier($identifier);

        return $exception;
    }

    /**
     * Email ile user bulur — panel User önce, AccountUser sonra.
     */
    public function findUser(string $identifier): ?UserInterface
    {
        $identifier = Credentials::email($identifier);

        $user = $this->entityManager->getRepository(User::class)->findOneBy(['email' => $identifier]);

        if ($user !== null) {
            return $user->enabled() ? $user : null;
        }

        $accountUser = $this->entityManager->getRepository(AccountUser::class)->findOneBy(['email' => $identifier]);

        if ($accountUser !== null && $accountUser->enabled()) {
            return $accountUser;
        }

        return null;
    }
}
