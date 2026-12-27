<?php

declare(strict_types=1);

namespace App\Module\Account\Service;

use App\Module\Account\Entity\Account;
use App\Module\Site\Entity\Domain;
use App\Shared\Database\Uuid;
use Doctrine\ORM\EntityManagerInterface;

final class Accounts
{
    public function __construct(private readonly EntityManagerInterface $entities)
    {
    }

    public function get(string $uuid): Account
    {
        $uuid = Uuid::parse($uuid) ?? throw new \InvalidArgumentException('Geçerli bir hesap UUID’si girin.');

        return $this->lookup($uuid) ?? throw new \RuntimeException('Hesap bulunamadı.');
    }

    public function find(string $uuid): ?Account
    {
        $uuid = Uuid::parse($uuid);

        return $uuid === null ? null : $this->lookup($uuid);
    }

    private function lookup(string $uuid): ?Account
    {
        return $this->entities->getRepository(Account::class)->findOneBy(['uuid' => $uuid]);
    }

    public function site(string $account, string $domain): Domain
    {
        return $this->findSite($account, trim($domain))
            ?? throw new \RuntimeException('Hesaba bağlı site bulunamadı.');
    }

    public function findSite(string $account, string $domain): ?Domain
    {
        $account = Uuid::parse($account);
        if ($account === null) {
            return null;
        }

        return $this->entities->createQueryBuilder()
            ->select('site', 'owner')
            ->from(Domain::class, 'site')
            ->join('site.account', 'owner')
            ->where('owner.uuid = :account', 'site.domainName = :domain')
            ->setParameter('account', $account)
            ->setParameter('domain', mb_strtolower($domain))
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function delete(Account $account): void
    {
        if (!$account->domains()->isEmpty() || !$account->sshUsers()->isEmpty()) {
            throw new \DomainException('Önce hesaba bağlı siteleri ve SSH kullanıcılarını kaldırın.');
        }

        $this->entities->remove($account);
        $this->entities->flush();
    }
}
