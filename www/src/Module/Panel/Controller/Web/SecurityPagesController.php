<?php

declare(strict_types=1);

namespace App\Module\Panel\Controller\Web;

use App\Module\Operation\Entity\Operation;
use App\Module\Operation\Status;
use App\Module\Panel\Entity\User;
use App\Module\Site\Entity\Domain;
use App\Module\WebServer\Entity\BlockedBot;
use App\Module\WebServer\Entity\BlockedIp;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final class SecurityPagesController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
    ) {
    }

    public function center(Request $request): Response
    {
        if ($request->query->get('view') !== 'details') {
            return $this->render('web/Panel/directory.html.twig', [
                'heading' => 'Güvenlik Merkezi',
                'description' => 'Erişim kurallarını denetleyin ve engellenen bağlantıları inceleyin.',
                'management' => 'Güvenlik raporu',
                'links' => [
                    'panelix_firewall' => ['Firewall / WAF', 'Ağ Kuralları'],
                    'panelix_fail2ban' => ['Fail2Ban', 'Erişim denemeleri'],
                    'panelix_ip_blocks' => ['IP engelleme', 'Engellenen adresler'],
                ],
            ]);
        }

        $blocked = $this->em->createQuery(
            'SELECT COUNT(b.id) AS total, SUM(CASE WHEN b.createdAt > :since THEN 1 ELSE 0 END) AS recent
             FROM '.BlockedIp::class.' b'
        )->setParameter('since', new \DateTimeImmutable('-7 days'))->getSingleResult();
        $users = $this->em->createQuery(
            'SELECT COUNT(u.id) AS total, SUM(CASE WHEN u.mfaEnabled = false THEN 1 ELSE 0 END) AS missing
             FROM '.User::class.' u'
        )->getSingleResult();
        $failed = $this->em->createQuery(
            'SELECT COUNT(o.id) FROM '.Operation::class.' o WHERE o.status = :status AND o.createdAt > :since'
        )->setParameter('status', Status::FAILED->value)
            ->setParameter('since', new \DateTimeImmutable('-24 hours'))
            ->getSingleScalarResult();

        return $this->render('web/Panel/security.html.twig', [
            'blockedTotal' => (int) $blocked['total'],
            'blockedRecent' => (int) $blocked['recent'],
            'blockedBots' => $this->em->getRepository(BlockedBot::class)->count([]),
            'failedOps' => (int) $failed,
            'mfaMissing' => (int) $users['missing'],
            'userTotal' => (int) $users['total'],
        ]);
    }

    public function ipBlocks(): Response
    {
        $blocked = $this->em->createQuery(
            'SELECT b, d, a FROM '.BlockedIp::class.' b JOIN b.domain d JOIN d.account a ORDER BY b.id DESC'
        )->setMaxResults(200)->getResult();

        return $this->render('web/Panel/ip-blocks.html.twig', [
            'blocked' => $blocked,
            'blockedCount' => $this->em->getRepository(BlockedIp::class)->count([]),
            'sites' => $this->em->createQuery('SELECT d.domainName, a.uuid AS account FROM '.Domain::class.' d JOIN d.account a ORDER BY d.domainName')->getArrayResult(),
        ]);
    }
}
