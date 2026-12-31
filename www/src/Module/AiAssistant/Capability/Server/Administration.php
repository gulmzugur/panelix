<?php

declare(strict_types=1);

namespace App\Module\AiAssistant\Capability\Server;

use App\Module\Account\Entity\Account;
use App\Module\Account\Entity\AccountUser;
use App\Module\Cloudflare\Service\Cloudflare;
use App\Module\Docker\Service\Docker;
use App\Module\Firewall\Entity\FirewallRule;
use App\Module\Firewall\Service\Firewall;
use App\Module\Site\Entity\Domain;
use App\Shared\Security\Credentials;
use Doctrine\ORM\EntityManagerInterface;

final class Administration
{
    public function __construct(private readonly EntityManagerInterface $em, private readonly Docker $docker,
        private readonly Firewall $firewall, private readonly Cloudflare $cloud, private readonly Credentials $credentials)
    {
    }

    public function run(array $step, #[\SensitiveParameter] string $password): string
    {
        ['op' => $op, 'name' => $name, 'type' => $type, 'text' => $text] = $step;
        if ($op === 'docker') {
            $containers = $this->docker->listContainers() ?? throw new \DomainException('Docker yanıt vermedi.');
            if ($type === 'list') {
                return implode("\n", array_map(static fn ($c) => $c['name'].' · '.$c['status'], $containers)) ?: 'Container yok.';
            }
            $container = array_column($containers, null, 'name')[$name] ?? throw new \DomainException('Container bulunamadı.');
            $this->docker->containerAction($container['id'], $type);
            $status = array_column($this->docker->listContainers() ?? [], 'state', 'id')[$container['id']] ?? null;
            if ($status !== ($type === 'stop' ? 'exited' : 'running')) {
                throw new \RuntimeException();
            }
            return $name.' · '.$status;
        }
        if ($op === 'firewall') {
            $repo = $this->em->getRepository(FirewallRule::class);
            if ($type === 'list') {
                return json_encode($this->firewall->inventory($repo->findAll()), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            }
            $rule = new FirewallRule('custom', $name, 'tcp', $text);
            if (Firewall::protectsPanel($rule) || in_array((int) $name, [22, 80, 443], true)) {
                throw new \DomainException('Yönetim ve web portlarını güvenlik duvarı ekranından yönetin.');
            }
            $current = $repo->findOneBy(['port' => $name, 'protocol' => 'tcp', 'sourceIp' => $rule->sourceIp()]);
            if ($type === 'allow' && !$current) {
                $this->firewall->allow($rule);
                $rule->toggle();
                $this->em->persist($rule);
            } elseif ($type === 'remove' && $current?->active()) {
                $this->firewall->remove($current);
                $this->em->remove($current);
            } else {
                throw new \DomainException('Kural zaten var veya etkin kural bulunamadı.');
            }
        } elseif ($op === 'account') {
            $account = $this->em->getRepository(Account::class)->findOneBy(['name' => $name]);
            if ($type === 'create') {
                $email = Credentials::email($text);
                if ($account || !$this->credentials->available($email) || !Credentials::valid($password, 12)) {
                    throw new \DomainException('Hesap adı, e-posta veya parola uygun değil.');
                }
                $account = new Account();
                $account->setName($name);
                $account->setStatus(Account::STATUS_ACTIVE);
                $account->setMaxDomains(1);
                $account->setMaxDatabases(1);
                $account->setMaxMailboxes(1);
                $account->setDiskQuotaBytes(1073741824);
                $account->setBandwidthLimitBytes(10737418240);
                $account->setPreferences(['contact' => $email]);
                $owner = new AccountUser();
                $owner->setRole(AccountUser::ROLE_OWNER);
                $owner->setFirstName($name);
                $owner->setLastName('');
                $owner->setEmail($email);
                $owner->setPassword(Credentials::hash($password));
                $account->addAccountUser($owner);
                $this->em->persist($account);
            } elseif ($type === 'limit' && $account) {
                $account->setMaxDomains((int) $text);
            } else {
                throw new \DomainException('Hesap bulunamadı.');
            }
        } else {
            throw new \DomainException('Bilinmeyen işlem.');
        }
        $this->em->flush();
        return 'Tamamlandı · '.$type.' · '.$name;
    }

    public function dns(Domain $site, array $step): string
    {
        ['name' => $name, 'type' => $type, 'title' => $record, 'text' => $content] = $step;
        $zone = $this->cloud->zone($site->getDomainName()) ?? throw new \DomainException('Cloudflare bölgesi bulunamadı.');
        $records = $this->cloud->listDnsRecords($zone['id']);
        if ($type === 'list') {
            return implode("\n", array_map(static fn ($r) => implode(' · ', [$r['id'], $r['name'], $r['type'],
                $r['type'] === 'TXT' ? '•••' : $r['content']]), $records)) ?: 'DNS kaydı yok.';
        }
        $host = ($name === '@' ? '' : $name.'.').$site->getDomainName();
        if ($record !== '') {
            $old = array_column($records, null, 'id')[$record] ?? null;
            if (!$old || $old['name'] !== $host || ($type !== 'delete' && $old['type'] !== $type)) {
                throw new \DomainException('Kayıt hedefle eşleşmedi.');
            }
        }
        if ($type === 'delete') {
            $this->cloud->deleteDnsRecord($zone['id'], $record);
        } else {
            $this->cloud->saveDnsRecord($zone['id'], $record ?: null, $type, $host, $content,
                $old['ttl'] ?? 1, $old['proxied'] ?? false, $old['priority'] ?? 10);
        }
        return 'DNS · '.$host.' · '.$type;
    }
}
