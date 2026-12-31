<?php

declare(strict_types=1);

namespace App\Module\Site\Creator;

use App\Module\Account\Entity\Account;
use App\Module\Site\Entity\Domain;
use App\Module\Site\Entity\NodejsSettings;

/**
 * Node.js domain oluşturucu: NodejsSettings + nginx vhost.
 */
class NodejsDomainCreator extends AbstractDomainCreator
{
    /**
     * @param array $data {
     *   domainName: string
     *   rootDirectory: string
     *   nodejsVersion: string
     *   port: int
     *   npmStartCommand: string|null
     *   userPassword: string|null
     * }
     */
    public function create(Account $account, array $data): Domain
    {
        $domainName = strtolower(trim($data['domainName']));

        $runtime = new \App\Module\Panel\Service\RuntimeVersion($this->commandExecutor, $this->entityManager);
        if (!in_array($data['nodejsVersion'], $runtime->installed('nodejs'), true)) {
            throw new \InvalidArgumentException('Sunucuda kurulu bir sürüm seçin.');
        }
        $this->assertPortAvailable((int) $data['port']);

        $domain = new Domain();
        $domain->setType(Domain::TYPE_NODEJS);
        $domain->setDomainName($domainName);
        $domain->setRootDirectory(trim($data['rootDirectory']));
        $domain->setUser($this->generateSystemUserName($account, $domainName));
        $domain->setVhostTemplate('nodejs');
        $domain->setSshKeys($data['sshKeys'] ?? null);
        $domain->setAccount($account);

        $nodejsSettings = new NodejsSettings();
        $nodejsSettings->setNodejsVersion($data['nodejsVersion']);
        $nodejsSettings->setPort((int) $data['port']);
        $nodeBin = '/opt/panelix/runtimes/node-'.$data['nodejsVersion'].'/bin';
        $prefix = is_executable($nodeBin.'/node') ? '/usr/bin/env PATH='.$nodeBin.':/usr/local/bin:/usr/bin:/bin ' : '';
        $nodejsSettings->setNpmStartCommand($prefix.($data['npmStartCommand'] ?? 'npm start'));
        $nodejsSettings->setDomain($domain);
        $domain->setNodejsSettings($nodejsSettings);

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
