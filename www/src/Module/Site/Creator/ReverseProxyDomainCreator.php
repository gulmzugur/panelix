<?php

declare(strict_types=1);

namespace App\Module\Site\Creator;

use App\Module\Account\Entity\Account;
use App\Module\Site\Entity\Domain;

/**
 * Reverse proxy domain oluşturucu: trafik reverseProxyUrl'e proxylanır.
 * Docroot yalnız ACME challenge dosyaları için kullanılır.
 */
class ReverseProxyDomainCreator extends AbstractDomainCreator
{
    /**
     * @param array $data {
     *   domainName: string
     *   reverseProxyUrl: string
     *   userPassword: string|null
     * }
     */
    public function create(Account $account, array $data): Domain
    {
        $domainName = strtolower(trim($data['domainName']));

        $domain = new Domain();
        $domain->setType(Domain::TYPE_REVERSE_PROXY);
        $domain->setDomainName($domainName);
        $domain->setRootDirectory('htdocs');
        $domain->setUser($this->generateSystemUserName($account, $domainName));
        $domain->setVhostTemplate('reverse-proxy');
        $domain->setReverseProxyUrl(trim($data['reverseProxyUrl']));
        $domain->setSshKeys($data['sshKeys'] ?? null);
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