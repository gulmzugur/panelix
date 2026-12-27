<?php

declare(strict_types=1);

namespace App\Module\Deploy\Controller\Web;

use App\Module\Deploy\Entity\GitAccount;
use App\Module\Deploy\GitHub\GitHubApiClient;
use App\Module\Deploy\GitLab\GitLabApiClient;
use App\Module\Panel\Service\EventQueue;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

/**
 * Git hesap bağlantıları.
 */
#[IsCsrfTokenValid(new Expression('request.getBaseUrl() ~ request.getPathInfo()'), tokenKey: '_csrf_token', methods: ['POST'])]
final class GitController extends AbstractController
{
    public function __construct(
        private readonly GitHubApiClient $gitHubClient,
        private readonly GitLabApiClient $gitLabClient,
    ) {
    }

    private function client(string $provider): GitHubApiClient|GitLabApiClient
    {
        return match ($provider) {
            GitAccount::PROVIDER_GITHUB => $this->gitHubClient,
            GitAccount::PROVIDER_GITLAB => $this->gitLabClient,
            default => throw $this->createNotFoundException(),
        };
    }

    private function listing(Request $request, string $provider): Response
    {
        return $this->redirectToRoute('html' === $request->getPreferredFormat('json') ? 'panelix_integrations' : 'panelix_'.$provider);
    }

    public function github(Request $request): Response
    {
        if ($request->getPreferredFormat('json') === 'html') {
            return $this->redirectToRoute('panelix_integrations', ['connect' => 'github']);
        }

        return new JsonResponse(['connected' => $this->gitHubClient->connected()]);
    }

    public function gitlab(Request $request): Response
    {
        if ($request->getPreferredFormat('json') === 'html') {
            return $this->redirectToRoute('panelix_integrations', ['connect' => 'gitlab']);
        }

        return new JsonResponse(['connected' => $this->gitLabClient->connected()]);
    }

    public function connect(Request $request, string $provider): Response
    {
        if (!$request->isMethod('POST')) {
            return new JsonResponse([
                'github' => $this->gitHubClient->connected(),
                'gitlab' => $this->gitLabClient->connected(),
            ]);
        }

        $token = $request->request->getString('token');

        try {
            if ($token === '' || preg_match('/\s/', $token)) {
                throw new \InvalidArgumentException();
            }
            $this->client($provider)->connect($token);

            EventQueue::addEvent(EventQueue::EVENT_GIT_ACCOUNT_CONNECT, $this->getUser(), ['provider' => $provider]);
            $this->addFlash('success', sprintf('%s bağlantısı kuruldu.', ucfirst($provider)));
        } catch (\Exception) {
            $this->addFlash('danger', 'Git sağlayıcısı bağlantıyı doğrulayamadı.');
        }

        return $this->listing($request, $provider);
    }

    public function disconnect(Request $request, string $provider): Response
    {
        $this->client($provider)->disconnect();
        EventQueue::addEvent(EventQueue::EVENT_GIT_ACCOUNT_DISCONNECT, $this->getUser(), ['provider' => $provider]);
        $this->addFlash('success', 'Depo bağlantısı kaldırıldı.');

        return $this->listing($request, $provider);
    }
}