<?php

declare(strict_types=1);

namespace App\Module\Ftp\Service;

use App\Module\Ftp\Entity\FtpUser;
use App\Module\Site\Entity\Domain;
use App\Shared\Database\Uuid;
use App\Shared\System\Provisioning;
use Doctrine\ORM\EntityManagerInterface;

final class Users
{
    public function __construct(
        private readonly EntityManagerInterface $entities,
        private readonly Provisioning $provisioning,
        private readonly FtpUserProvisioner $provisioner,
    ) {
    }

    /** @return list<FtpUser> */
    public function list(): array
    {
        return $this->entities->getRepository(FtpUser::class)->createQueryBuilder('u')
            ->join('u.domain', 'site')->join('site.account', 'owner')->addSelect('site', 'owner')
            ->orderBy('u.userName', 'ASC')
            ->getQuery()->getResult();
    }

    public function find(string $uuid, ?Domain $site): ?FtpUser
    {
        $uuid = Uuid::parse($uuid);
        if ($uuid === null) {
            return null;
        }

        $criteria = ['uuid' => $uuid];
        if ($site !== null) {
            $criteria['domain'] = $site;
        }

        return $this->entities->getRepository(FtpUser::class)->findOneBy($criteria);
    }

    public function named(string $name): ?FtpUser
    {
        return $this->entities->getRepository(FtpUser::class)->findOneBy(['userName' => $name]);
    }

    public function create(Domain $site, string $name, string $password, string $directory = '', bool $active = true): FtpUser
    {
        $name = strtolower(trim($name));
        if (!preg_match('/^[a-z][a-z0-9_-]{2,31}$/D', $name) || preg_match('/[\r\n\x00]/', (string) $password)) {
            throw new \InvalidArgumentException('Invalid credentials');
        }
        if ($this->named($name) !== null) {
            throw new \DomainException('FTP user already exists');
        }

        $user = new FtpUser();
        $user->setDomain($site);
        $user->setUserName($name);
        $user->setPassword($password);
        $user->setDirectory($directory !== '' ? $directory : $site->userHome());
        $user->setIsActive($active);

        $this->provisioning->register($user, $this->provisioner->create(...));

        return $user;
    }

    public function update(FtpUser $user, string $directory, string $password): bool
    {
        $changed = $directory !== '' && $directory !== $user->directory();
        if (!$changed && $password === '') {
            return false;
        }

        try {
            if ($changed) {
                $user->setDirectory($directory);
                $this->provisioner->updateDirectory($user);
            }
            if ($password !== '') {
                $user->setPassword($password);
                if ($user->active()) {
                    $this->provisioner->updatePassword($user);
                }
            }
        } catch (\Throwable $error) {
            $this->entities->refresh($user);
            throw $error;
        }

        $this->entities->flush();

        return true;
    }

    public function delete(FtpUser $user): void
    {
        $this->provisioner->delete($user);
        $this->entities->remove($user);
        $this->entities->flush();
    }
}
