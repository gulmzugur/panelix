<?php

declare(strict_types=1);

namespace App\Module\Site\Controller\Web;

use App\Module\Account\Entity\Account;
use App\Module\Panel\Service\EventQueue;
use App\Module\Site\Service\Provisioning;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final class NewDomainController extends AbstractController
{
    public function __construct(private readonly Provisioning $provisioning, private readonly \App\Module\Ssl\Service\SiteDns $dns)
    {
    }

    public function index(Request $request, Account $owner, string $type = ''): Response
    {
        if (!$request->isMethod('POST')) {
            return $this->form($owner, $type);
        }

        $input = $request->request;
        if (!$this->isCsrfTokenValid('new-site-'.$owner->uuid(), $input->getString('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }

        try {
            $site = $this->provisioning->create($owner, $type, $input);
        } catch (\DomainException $exception) {
            $this->addFlash('danger', $exception->getMessage());

            return $this->form($owner, $type);
        } catch (\InvalidArgumentException $exception) {
            $this->addFlash('danger', $exception->getMessage());

            return $this->form($owner, $type);
        } catch (\Exception) {
            $this->addFlash('danger', 'Site oluşturulamadı. Alan adını, dizini ve uygulama ayarlarını kontrol edin.');

            return $this->form($owner, $type);
        }

        EventQueue::addEvent(EventQueue::EVENT_DOMAIN_ADD, $this->getUser(), ['domainName' => $site->getDomainName()]);
        $target = ['account' => $owner->uuid(), 'domain' => $site->getDomainName()];

        // Site kaydedildi. Ek ayarlar başarısız olsa da kullanıcı aynı siteyi yeniden oluşturmaz.
        if ($this->isGranted('ROLE_ADMIN') || $this->isGranted('ROLE_SUPER_ADMIN')) {
            try {
                $this->provisioning->configure($site, $input->getBoolean('mail'), $input->getBoolean('backup'));
            } catch (\Exception) {
                $this->addFlash('danger', 'Site oluşturuldu. E-posta ve yedekleme ayarlarını kontrol edin.');

                return $this->redirectToRoute('panelix_domain', $target);
            }
        }

        if ($this->isGranted('ROLE_ADMIN') || $this->isGranted('ROLE_SUPER_ADMIN')) {
            try {
                $this->dns->link($site);
            } catch (\Throwable) {
                $this->addFlash('warning', 'Cloudflare bölgesi bağlanamadı. DNS kayıtlarını kontrol edin.');
            }
        }
        $this->addFlash('success', 'Site oluşturuldu. DNS eşleştiğinde Let’s Encrypt otomatik olarak çalışır.');

        return $this->redirectToRoute('panelix_domain_certificates', $target);
    }

    private function form(Account $owner, string $type): Response
    {
        return $this->render('web/Domain/new.html.twig', ['account' => $owner, 'type' => $type]);
    }
}
