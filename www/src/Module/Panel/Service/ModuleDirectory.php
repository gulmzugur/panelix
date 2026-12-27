<?php

declare(strict_types=1);

namespace App\Module\Panel\Service;

use App\Module\Account\Entity\Account;
use App\Module\Account\Entity\AccountUser;
use App\Module\Site\Entity\Domain;
use Doctrine\ORM\EntityManagerInterface;

/** Panel-wide selectors. Scoped account and domain pages use their own controllers. */
final class ModuleDirectory
{
    public function __construct(private readonly EntityManagerInterface $em, private readonly RuntimeVersion $versions)
    {
    }

    /** @return list<array{account: string, name: string}|array{account: string, domain: string}> */
    public function search(string $term, ?Account $owner): array
    {
        $accounts = $this->em->createQueryBuilder()
            ->select('a.uuid AS account, a.name')
            ->from(Account::class, 'a')
            ->where('LOCATE(:term, LOWER(a.name)) > 0')
            ->orderBy('a.name');

        $sites = $this->em->createQueryBuilder()
            ->select('a.uuid AS account, d.domainName AS domain')
            ->from(Domain::class, 'd')
            ->join('d.account', 'a')
            ->where('LOCATE(:term, LOWER(d.domainName)) > 0')
            ->orderBy('d.domainName');

        $results = [];
        foreach ([$accounts, $sites] as $query) {
            if ($owner !== null) {
                $query->andWhere('a.id = :owner')->setParameter('owner', $owner->id());
            }
            $query->setParameter('term', mb_strtolower($term))->setMaxResults(12);
            $results = array_merge($results, $query->getQuery()->getArrayResult());
        }

        return $results;
    }

    public function accounts(): array
    {
        return $this->em->createQuery(
            'SELECT a.uuid, a.name, MIN(u.email) AS email FROM '.Account::class.' a
             LEFT JOIN a.accountUsers u WITH u.role = :owner GROUP BY a.id, a.uuid, a.name ORDER BY a.id'
        )->setParameter('owner', AccountUser::ROLE_OWNER)->getArrayResult();
    }

    public function mailAccounts(): array
    {
        return $this->em->createQuery(
            'SELECT a.uuid, a.name, COUNT(DISTINCT m.id) AS domains, COUNT(b.id) AS boxes
             FROM '.Domain::class.' d JOIN d.account a
             JOIN App\Module\Mail\Entity\MailDomain m WITH m.domain = d.domainName
             LEFT JOIN App\Module\Mail\Entity\Mailbox b WITH b.mailDomain = m
             GROUP BY a.id, a.uuid, a.name ORDER BY a.id'
        )->getArrayResult();
    }

    public function sites(bool $workersOnly = false): array
    {
        $query = $this->em->createQueryBuilder()
            ->select('d.domainName, d.type, a.uuid AS account, a.name AS owner, a.status, p.phpVersion, n.nodejsVersion, y.pythonVersion')
            ->from(Domain::class, 'd')
            ->join('d.account', 'a')
            ->leftJoin('d.phpSettings', 'p')
            ->leftJoin('d.nodejsSettings', 'n')
            ->leftJoin('d.pythonSettings', 'y')
            ->orderBy('d.id');
        if ($workersOnly) {
            $query->where('d.type IN (:types) OR d.supervisorProcesses IS NOT EMPTY')
                ->setParameter('types', [Domain::TYPE_PHP, Domain::TYPE_NODEJS, Domain::TYPE_PYTHON, Domain::TYPE_GO]);
        }

        $sites = $query->getQuery()->getArrayResult();
        $go = null;
        foreach ($sites as &$site) {
            $site['suspended'] = $site['status'] === Account::STATUS_SUSPENDED;
            $site['runtime'] = trim(match ($site['type']) {
                Domain::TYPE_PHP => 'PHP '.$site['phpVersion'],
                Domain::TYPE_NODEJS => 'Node.js '.$site['nodejsVersion'],
                Domain::TYPE_PYTHON => 'Python '.$site['pythonVersion'],
                Domain::TYPE_GO => 'Go '.($go ??= $this->versions->go()),
                Domain::TYPE_STATIC => 'Statik',
                Domain::TYPE_REVERSE_PROXY => 'Reverse Proxy',
                default => $site['type'],
            });
        }

        return $sites;
    }
}
