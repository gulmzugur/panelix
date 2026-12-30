<?php

declare(strict_types=1);

namespace App\Module\Ssh\Service;

use App\Module\Account\Entity\Account;
use App\Module\Ssh\Entity\SshUser;
use App\Shared\Database\Uuid;
use App\Shared\System\Provisioning;
use Doctrine\ORM\EntityManagerInterface;

final class Users
{
    public function __construct(
        private readonly EntityManagerInterface $entities,
        private readonly Provisioning $provisioning,
        private readonly SshUserProvisioner $provisioner,
    ) {
    }

    /** @return list<SshUser> */
    public function list(): array
    {
        return $this->entities->getRepository(SshUser::class)->createQueryBuilder('u')
            ->join('u.account', 'owner')->addSelect('owner')
            ->orderBy('u.userName', 'ASC')
            ->getQuery()->getResult();
    }

    public function find(string $uuid, ?Account $account): ?SshUser
    {
        $uuid = Uuid::parse($uuid);
        if ($uuid === null) {
            return null;
        }

        $criteria = ['uuid' => $uuid];
        if ($account !== null) {
            $criteria['account'] = $account;
        }

        return $this->entities->getRepository(SshUser::class)->findOneBy($criteria);
    }

    public function named(string $name): ?SshUser
    {
        return $this->entities->getRepository(SshUser::class)->findOneBy(['userName' => $name]);
    }

    public function create(Account $account, string $name, ?string $password, ?string $keys): SshUser
    {
        $name = strtolower(trim($name));
        if (!preg_match('/^[a-z][a-z0-9_-]{2,31}$/D', $name) || preg_match('/[\r\n\x00]/', (string) $password)) {
            throw new \InvalidArgumentException('Invalid credentials');
        }
        if ($this->named($name) !== null || (function_exists('posix_getpwnam') && posix_getpwnam($name))) {
            throw new \DomainException('SSH user already exists');
        }

        $user = new SshUser();
        $user->setAccount($account);
        $user->setUserName($name);
        $user->setSshKeys($keys !== '' ? $keys : null);
        if ($password !== null && $password !== '') {
            $user->setPassword($password);
        }

        $this->provisioning->register($user, $this->provisioner->create(...));

        return $user;
    }

    public function update(SshUser $user, string $keys, string $password): bool
    {
        $changed = $keys !== '' && $keys !== $user->keys();
        if (!$changed && $password === '') {
            return false;
        }

        try {
            if ($changed) {
                $user->setSshKeys($keys);
                $this->provisioner->updateKeys($user);
            }
            if ($password !== '') {
                $user->setPassword($password);
                $this->provisioner->updatePassword($user);
            }
        } catch (\Throwable $error) {
            $this->entities->refresh($user);
            throw $error;
        }

        $this->entities->flush();

        return true;
    }

    public function delete(SshUser $user): void
    {
        $this->provisioner->delete($user);
        $this->entities->remove($user);
        $this->entities->flush();
    }
}
