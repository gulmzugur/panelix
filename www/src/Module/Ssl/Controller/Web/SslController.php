<?php

declare(strict_types=1);

namespace App\Module\Ssl\Controller\Web;

use App\Module\Panel\Service\EventQueue;
use App\Module\Site\Entity\Domain;
use App\Module\Ssl\Entity\Certificate;
use App\Module\Ssl\Service\Certificates;
use App\Shared\Database\Uuid;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

#[IsCsrfTokenValid(new Expression('request.getBaseUrl() ~ request.getPathInfo()'), tokenKey: '_csrf_token', methods: ['POST'])]
final class SslController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly Certificates $certificates,
    ) {
    }

    public function certificates(Domain $site, \App\Module\Ssl\Service\SiteDns $dns): Response
    {
        return $this->render('web/Domain/ssl.html.twig', ['domain' => $site, 'dnsRows' => $dns->records($site)]);
    }

    public function importCertificate(Request $request, Domain $site): Response
    {
        if (!$request->isMethod('POST')) {
            return $this->listing($site);
        }

        $input = $request->request;
        $domain = $site->getDomainName();
        $names = explode(',', $input->getString('certificateDomains', $domain));
        $chain = trim($input->getString('certificate'))."\n".trim($input->getString('chain'))."\n";
        try {
            $certificate = $this->certificates->install($site, $chain, $input->getString('privateKey'), $names);
            $this->record(EventQueue::EVENT_SSL_CERTIFICATE_INSTALL, $site, $certificate);
            $this->addFlash('success', 'Sertifika kuruldu.');
        } catch (\InvalidArgumentException) {
            $this->addFlash('danger', 'Sertifikanın tarihini, alan adlarını, zinciri ve özel anahtarı kontrol edin.');
        } catch (\Exception) {
            $this->addFlash('danger', 'Sertifika uygulanamadı.');
        }

        return $this->listing($site);
    }

    public function newLetsEncryptCertificate(Request $request, Domain $site): Response
    {
        if ($request->isMethod('POST')) {
            $this->issue($request, $site);
        }

        return $this->listing($site);
    }

    public function installCertificate(Request $request, Domain $site): Response
    {
        if (!$request->isMethod('POST')) {
            return new JsonResponse([
                'uuid' => $site->uuid(),
                'domainName' => $site->getDomainName(),
                'certificate' => $site->activeCertificate()?->uuid(),
                'activeCertificate' => $site->activeCertificate()?->name(),
                'certificates' => $site->certificates()->count(),
            ]);
        }

        $this->issue($request, $site);

        return $this->redirectToRoute('panelix_domain', [
            'account' => $site->account()->uuid(),
            'domain' => $site->getDomainName(),
        ]);
    }

    private function issue(Request $request, Domain $site): void
    {
        $names = $request->request->all()['certificateDomains'] ?? [];
        if (!is_array($names)) {
            $names = array_map('trim', explode(',', $names));
        }
        $allowed = \App\Module\Ssl\Service\SiteDns::names($site);
        if (!in_array($site->getDomainName(), $names, true) || array_filter($names, static fn ($name) => !in_array($name, $allowed, true))) {
            $this->addFlash('danger', 'Ana alan adını ve yalnızca bu siteye bağlı adları seçin.');
            return;
        }
        $names = array_values(array_unique($names));
        $trial = $request->request->getBoolean('dryRun');
        try {
            $certificate = $this->certificates->issue($site, $names, $trial);
            if (!$trial) {
                $this->record(EventQueue::EVENT_SSL_CERTIFICATE_INSTALL, $site, $certificate);
            }
            $this->addFlash('success', $trial ? 'Sertifika denemesi tamamlandı.' : 'Sertifika kuruldu.');
        } catch (\InvalidArgumentException) {
            $this->addFlash('danger', 'Sertifika adları bu siteye ait olmalıdır.');
        } catch (\Exception) {
            $this->addFlash('danger', 'Sertifika uygulanamadı.');
        }
    }

    public function renewal(Request $request, Domain $site, string $certificate): Response
    {
        $cert = $this->certificate($site, $certificate);
        if ($site->activeCertificate() !== $cert || Certificate::TYPE_LETS_ENCRYPT !== $cert->type()) {
            throw $this->createNotFoundException();
        }

        $enabled = $request->request->getString('enabled');
        if (!in_array($enabled, ['0', '1'], true)) {
            throw new \Symfony\Component\HttpKernel\Exception\BadRequestHttpException('Geçersiz yenileme seçimi.');
        }
        $cert->setAutoRenew($enabled === '1');
        $this->entityManager->flush();
        $this->record(EventQueue::EVENT_SSL_CERTIFICATE_RENEWAL, $site, $cert);
        $this->addFlash('success', 'Otomatik yenileme ayarı kaydedildi.');

        return $this->listing($site);
    }

    public function deleteCertificate(Domain $site, string $certificate): Response
    {
        $cert = $this->certificate($site, $certificate);
        try {
            $this->certificates->delete($site, $cert);
        } catch (\Exception) {
            $this->addFlash('danger', 'Sertifika kaldırılamadı.');

            return $this->listing($site);
        }

        $this->record(EventQueue::EVENT_SSL_CERTIFICATE_DELETE, $site, $cert);
        $this->addFlash('success', 'Sertifika silindi.');

        return $this->listing($site);
    }

    private function certificate(Domain $site, string $uuid): Certificate
    {
        return $this->entityManager->getRepository(Certificate::class)->findOneBy([
            'domain' => $site,
            'uuid' => Uuid::parse($uuid) ?? throw $this->createNotFoundException(),
        ]) ?? throw $this->createNotFoundException();
    }

    private function record(string $event, Domain $site, Certificate $certificate): void
    {
        EventQueue::addEvent($event, $this->getUser(), [
            'uuid' => $certificate->uuid(),
            'account' => $site->account()->uuid(),
            'domain' => $site->uuid(),
            'domainName' => $site->getDomainName(),
            'domains' => $certificate->domains(),
            'type' => $certificate->type(),
            'autoRenew' => $certificate->autoRenew(),
        ]);
    }

    private function listing(Domain $site): Response
    {
        return $this->redirectToRoute('panelix_domain_certificates', [
            'account' => $site->account()->uuid(),
            'domain' => $site->getDomainName(),
        ]);
    }
}
