<?php

declare(strict_types=1);

namespace App\Shared\Security;

use App\Module\Account\Entity\AccountUser;
use App\Module\Panel\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

final class Credentials
{
    public function __construct(private readonly EntityManagerInterface $entities)
    {
    }

    public static function email(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    public function panel(string $email): ?User
    {
        return $this->entities->getRepository(User::class)->findOneBy(['email' => self::email($email)]);
    }

    public function available(string $email, ?AccountUser $current = null): bool
    {
        $email = self::email($email);
        if (strlen($email) > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        // Panel kullanıcıları ve hesap üyeleri aynı giriş ekranını kullanır.
        if ($this->entities->getRepository(User::class)->count(['email' => $email])) {
            return false;
        }
        $member = $this->entities->getRepository(AccountUser::class)->findOneBy(['email' => $email]);

        return $member === null || $member === $current;
    }

    public static function valid(string $password, int $minimum = 8): bool
    {
        return strlen($password) <= 72 && !str_contains($password, "\0") && mb_strlen($password) >= $minimum;
    }

    public static function hash(string $password, int $minimum = 8): string
    {
        if (!self::valid($password, $minimum)) {
            throw new \InvalidArgumentException(sprintf('Şifre en az %d karakter ve en fazla 72 bayt olmalıdır.', $minimum));
        }

        return password_hash($password, PASSWORD_DEFAULT);
    }
}
