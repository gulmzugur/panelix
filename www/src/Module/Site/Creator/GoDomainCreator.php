<?php

declare(strict_types=1);

namespace App\Module\Site\Creator;

use App\Module\Account\Entity\Account;
use App\Module\Site\Entity\Domain;

/**
 * Go uygulaması için ayrılmış yerel port ve Nginx vhost.
 */
class GoDomainCreator extends AbstractDomainCreator
{
    /**
     * @param array $data {
     *   domainName: string
     *   rootDirectory: string
     *   userPassword: string|null
     *   sshKeys: string|null
     * }
     */
    public function create(Account $account, array $data): Domain
    {
        $domainName = strtolower(trim($data['domainName']));

        $domain = new Domain();
        $domain->setType(Domain::TYPE_GO);
        $port = (int) $data['port'];
        $domain->setGoPort($port);
        $this->assertPortAvailable($port);
        $domain->setDomainName($domainName);
        $domain->setRootDirectory(trim($data['rootDirectory']));
        $domain->setUser($this->generateSystemUserName($account, $domainName));
        $domain->setSshKeys($data['sshKeys'] ?? null);
        $domain->setVhostTemplate('go');
        $domain->setAccount($account);

        $this->entityManager->persist($domain);
        $this->entityManager->flush();

        try {
            $this->createSystemUser($domain, $data['userPassword'] ?? '');
            $this->nginx->create($domain);
        } catch (\Exception $exception) {
            try {
                $this->entityManager->remove($domain);
                $this->entityManager->flush();
            } catch (\Exception $e) {
            }

            throw $exception;
        }

        return $domain;
    }
}