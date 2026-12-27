<?php

declare(strict_types=1);

namespace App\Module\Site\Creator;

use App\Module\Account\Entity\Account;
use App\Module\Site\Entity\Domain;

/**
 * PHP domain oluşturucu: PhpSettings + FPM pool + nginx vhost.
 * Sıra bilinçli: önce DB persist, sonra sistem; hata durumunda DB kaydı silinir.
 */
class PhpDomainCreator extends AbstractDomainCreator
{
    /**
     * @param array $data {
     *   domainName: string
     *   rootDirectory: string
     *   phpVersion: string
     *   userPassword: string|null
     *   vhostTemplate: string|null
     *   sshKeys: string|null
     * }
     */
    public function create(Account $account, array $data): Domain
    {
        $domainName = strtolower(trim($data['domainName']));
        $rootDirectory = trim($data['rootDirectory']);
        $phpVersion = $data['phpVersion'];
        $vhostTemplate = $data['vhostTemplate'] ?? 'generic';

        // 1. Domain entity
        $domain = new Domain();
        $domain->setType(Domain::TYPE_PHP);
        $domain->setDomainName($domainName);
        $domain->setRootDirectory($rootDirectory);
        $domain->setUser($this->generateSystemUserName($account, $domainName));
        $domain->setSshKeys($data['sshKeys'] ?? null);
        $domain->setVhostTemplate($vhostTemplate);
        $domain->setAccount($account);

        $this->createPhpSettings($domain, $phpVersion);

        // 2. Persist
        $this->entityManager->persist($domain);
        $this->entityManager->flush();

        try {
            // 3. Sistem tarafı
            $this->createSystemUser($domain, $data['userPassword'] ?? '');
            $this->phpFpm->createPool($domain);
            $this->nginx->create($domain);
        } catch (\Exception $exception) {
            // Rollback: kayıt silinir, hata yukarı fırlatılır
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