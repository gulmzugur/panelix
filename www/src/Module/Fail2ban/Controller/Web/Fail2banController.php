<?php

declare(strict_types=1);

namespace App\Module\Fail2ban\Controller\Web;

use App\Module\Fail2ban\Service\Fail2ban;
use App\Module\WebServer\Entity\BlockedIp;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

#[IsCsrfTokenValid(new Expression('request.getBaseUrl() ~ request.getPathInfo()'), tokenKey: '_csrf_token', methods: ['POST'])]
final class Fail2banController extends AbstractController
{
    public function __construct(private readonly Fail2ban $client)
    {
    }

    public function index(EntityManagerInterface $entities): Response
    {
        return $this->render('web/Fail2ban/index.html.twig', [
            'overview' => $this->client->overview(),
            'blockedCount' => $entities->getRepository(BlockedIp::class)->count([]),
        ]);
    }

    public function jail(string $jail): Response
    {
        $status = $this->client->status($jail);

        if ($status === null) {
            throw $this->createNotFoundException();
        }

        return $this->render('web/Fail2ban/jail.html.twig', [
            'jail' => $status,
        ]);
    }

    public function ban(Request $request, string $jail): Response
    {
        return $this->change($request, $jail, true);
    }

    public function unban(Request $request, string $jail): Response
    {
        return $this->change($request, $jail, false);
    }

    private function change(Request $request, string $jail, bool $ban): Response
    {
        $ip = trim($request->request->getString('ip'));

        try {
            $changed = $ban
                ? $this->client->ban($jail, $ip, $this->getUser())
                : $this->client->unban($jail, $ip, $this->getUser());

            if ($changed) {
                $this->addFlash('success', $ban ? $ip.' adresi engellendi.' : $ip.' adresinin engeli kaldırıldı.');
            } else {
                $this->addFlash('warning', $ban ? 'Bu adres zaten engelli.' : 'Bu adres için engel bulunamadı.');
            }
        } catch (\InvalidArgumentException) {
            $this->addFlash('danger', 'Geçerli bir IPv4 veya IPv6 adresi girin.');
        } catch (\RuntimeException) {
            $this->addFlash('danger', 'Fail2ban işlemi tamamlanamadı. Servisi kontrol edin.');
        }

        return $this->redirectToRoute('panelix_fail2ban_jail', ['jail' => $jail]);
    }
}
