<?php

declare(strict_types=1);

namespace App\Module\WebServer\Controller\Web;

use App\Module\Account\Entity\AccountUser;
use App\Module\Site\Entity\Domain;
use App\Module\WebServer\Service\Rules;
use App\Shared\Security\AccountPolicy;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

#[IsCsrfTokenValid(new Expression('request.getBaseUrl() ~ request.getPathInfo()'), tokenKey: '_csrf_token', methods: ['POST'])]
final class ProtectionController extends AbstractController
{
    public function __construct(
        private readonly Rules $rules,
        private readonly AccountPolicy $policy,
    ) {
    }

    private function canManage(): bool
    {
        $user = $this->getUser();

        return !$user instanceof AccountUser || $this->policy->allows($user, 'edit');
    }

    public function security(Request $request, Domain $site): Response
    {
        if ($request->query->get('view') !== 'details') {
            return $this->render('web/Panel/directory.html.twig', [
                'heading' => 'Güvenlik',
                'description' => 'Ayrıntıları görmek için bir kayıt seçin.',
                'management' => 'IP ve bot kuralları',
                'links' => [
                    'panelix_domain_certificates' => ['TLS sertifikası', 'Geçerlilik ve yenileme'],
                    'panelix_domain_ssh_keys' => ['Erişim', 'SSH ve SFTP'],
                    'panelix_domain_logs' => ['Kayıtlar', 'Erişim geçmişi'],
                ],
                'domain' => $site,
            ]);
        }

        return $this->render('web/Domain/protection.html.twig', ['domain' => $site, 'can_manage' => $this->canManage()]);
    }

    public function change(Request $request, Domain $site, string $kind, ?string $rule = null): Response
    {
        if (!$this->canManage()) {
            throw $this->createAccessDeniedException();
        }

        $target = ['account' => $site->account()->uuid(), 'domain' => $site->getDomainName(), 'view' => 'details'];
        $value = $rule === null ? trim($request->request->getString('value')) : '';
        try {
            $applied = $rule === null
                ? $this->rules->add($site, $kind, $value)
                : $this->rules->remove($site, $kind, $rule);
        } catch (\Exception) {
            $this->addFlash('danger', 'Kural kaydedilemedi. Nginx yapılandırmasını kontrol edin.');

            return $this->redirectToRoute('panelix_domain_security', $target);
        }

        if (!$applied) {
            if ($rule !== null) {
                throw $this->createNotFoundException();
            }

            return $this->render('web/Domain/protection.html.twig', [
                'domain' => $site, 'can_manage' => true, 'invalid' => $kind, 'value' => $value,
            ], new Response(status: 422));
        }

        $this->addFlash('success', 'Koruma kuralları uygulandı.');

        return $this->redirectToRoute('panelix_domain_security', $target);
    }
}
