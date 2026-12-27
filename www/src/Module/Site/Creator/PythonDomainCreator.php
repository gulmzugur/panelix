<?php

declare(strict_types=1);

namespace App\Module\Site\Creator;

use App\Module\Account\Entity\Account;
use App\Module\Site\Entity\Domain;
use App\Module\Site\Entity\PythonSettings;

/**
 * Python domain oluşturucu: PythonSettings + nginx vhost.
 */
class PythonDomainCreator extends AbstractDomainCreator
{
    /**
     * @param array $data {
     *   domainName: string
     *   rootDirectory: string
     *   pythonVersion: string
     *   port: int
     *   startCommand: string|null
     *   userPassword: string|null
     * }
     */
    public function create(Account $account, array $data): Domain
    {
        $domainName = strtolower(trim($data['domainName']));

        $runtime = new \App\Module\Panel\Service\RuntimeVersion($this->commandExecutor, $this->entityManager);
        if (!in_array($data['pythonVersion'], $runtime->installed('python'), true)) {
            throw new \InvalidArgumentException('Sunucuda kurulu bir sürüm seçin.');
        }
        $this->assertPortAvailable((int) $data['port']);

        $domain = new Domain();
        $domain->setType(Domain::TYPE_PYTHON);
        $domain->setDomainName($domainName);
        $domain->setRootDirectory(trim($data['rootDirectory']));
        $domain->setUser($this->generateSystemUserName($account, $domainName));
        $domain->setVhostTemplate('python');
        $domain->setSshKeys($data['sshKeys'] ?? null);
        $domain->setAccount($account);

        $pythonSettings = new PythonSettings();
        $pythonSettings->setPythonVersion($data['pythonVersion']);
        $pythonSettings->setPort((int) $data['port']);
        $pythonSettings->setStartCommand($data['startCommand'] ?? 'gunicorn app:app');
        $pythonSettings->setDomain($domain);
        $domain->setPythonSettings($pythonSettings);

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
