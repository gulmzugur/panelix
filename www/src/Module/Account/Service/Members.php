<?php

declare(strict_types=1);

namespace App\Module\Account\Service;

use App\Module\Account\Entity\Account;
use App\Module\Account\Entity\AccountUser;
use App\Shared\Database\Uuid;
use App\Shared\Security\Credentials;
use Doctrine\ORM\EntityManagerInterface;

final class Members
{
    public const ROLES = [AccountUser::ROLE_ADMIN, AccountUser::ROLE_DEPLOYER, AccountUser::ROLE_VIEWER];

    public function __construct(
        private readonly EntityManagerInterface $entities,
        private readonly Credentials $credentials,
    ) {
    }

    public function find(Account $account, string $uuid): ?AccountUser
    {
        $uuid = Uuid::parse($uuid);
        if ($uuid === null) {
            return null;
        }

        return $this->entities->getRepository(AccountUser::class)->findOneBy([
            'account' => $account,
            'uuid' => $uuid,
        ]);
    }

    /** @return list<AccountUser> */
    public function list(?Account $account): array
    {
        $query = $this->entities->getRepository(AccountUser::class)->createQueryBuilder('m')
            ->join('m.account', 'owner')->addSelect('owner')
            ->orderBy('m.email', 'ASC');
        if ($account !== null) {
            $query->where('m.account = :account')->setParameter('account', $account);
        }

        return $query->getQuery()->getResult();
    }

    public function add(Account $account, string $role, string $email, string $first, string $last, string $password): AccountUser
    {
        if (AccountUser::ROLE_OWNER === $role) {
            if ($account->owner()) {
                throw new \DomainException('Hesap sahibi zaten mevcut.');
            }
        } elseif (!in_array($role, self::ROLES, true)) {
            throw new \DomainException('Geçersiz üye rolü.');
        }

        $email = Credentials::email($email);
        $first = trim($first);
        $last = trim($last);
        if ('' === $first || '' === $last || mb_strlen($first) > 64 || mb_strlen($last) > 64) {
            throw new \InvalidArgumentException('Ad ve soyad alanlarını kontrol edin.');
        }
        if (!$this->credentials->available($email)) {
            throw new \InvalidArgumentException('E-posta adresi geçersiz veya kullanımda.');
        }

        $member = new AccountUser();
        $member->setEmail($email);
        $member->setFirstName($first);
        $member->setLastName($last);
        $member->setPassword(Credentials::hash($password));
        $member->setRole($role);
        $account->addAccountUser($member);
        $this->entities->persist($member);
        $this->entities->flush();

        return $member;
    }

    public function role(AccountUser $member, string $role): void
    {
        if ($member->role() === AccountUser::ROLE_OWNER || !in_array($role, self::ROLES, true)) {
            throw new \DomainException('Geçersiz rol değişikliği.');
        }

        $member->setRole($role);
        $this->entities->flush();
    }

    public function status(AccountUser $member, bool $enabled): void
    {
        if (!$enabled && $member->role() === AccountUser::ROLE_OWNER) {
            throw new \DomainException('Hesap sahibi askıya alınamaz.');
        }

        $member->setEnabled($enabled);
        $this->entities->flush();
    }

    public function reset(AccountUser $member, string $password): void
    {
        $member->setPassword(Credentials::hash($password));
        $this->entities->flush();
    }

    public function delete(AccountUser $member): void
    {
        if ($member->role() === AccountUser::ROLE_OWNER) {
            throw new \DomainException('Hesap sahibi silinemez.');
        }

        $member->account()->removeAccountUser($member);
        $this->entities->remove($member);
        $this->entities->flush();
    }
}
