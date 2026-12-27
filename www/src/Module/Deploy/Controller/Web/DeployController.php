<?php

declare(strict_types=1);

namespace App\Module\Deploy\Controller\Web;

use App\Module\Deploy\Entity\Deployment;
use App\Module\Deploy\Entity\DeploySettings;
use App\Module\Deploy\Git\Deployer;
use App\Module\Deploy\GitHub\GitHubApiClient;
use App\Module\Deploy\GitLab\GitLabApiClient;
use App\Module\Panel\Service\EventQueue;
use App\Module\Site\Entity\Domain;
use App\Shared\Database\Uuid;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

final class DeployController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly Deployer $deployer,
        private readonly GitHubApiClient $gitHubClient,
        private readonly GitLabApiClient $gitLabClient,
    ) {
    }

    public function index(Domain $site): Response
    {
        $settings = $site->deploySettings();

        return $this->render('web/Domain/deploy.html.twig', [
            'domain' => $site,
            'deploySettings' => $settings,
            'history' => $site->deployments(),
        ]);
    }

    /**
     * Repository bağlama/ayarlar (POST) + mevcut bağlantı (GET).
     */
    #[IsCsrfTokenValid(new Expression('request.getBaseUrl() ~ request.getPathInfo()'), tokenKey: '_csrf_token', methods: ['POST'])]
    public function repository(Request $request, Domain $site): Response
    {
        $domain = $site->getDomainName();

        if ($request->isMethod('POST')) {
            $settings = $site->deploySettings() ?? new DeploySettings();
            $settings->setDomain($site);
            $provider = $request->request->getString('provider', 'manual');
            $repo = trim($request->request->getString('repositoryUrl'));
            $branch = $request->request->getString('branch', 'main');
            $auto = $request->request->getBoolean('autoDeploy');
            $secret = $request->request->getString('webhookSecret');
            $changed = $provider !== $settings->provider() || $repo !== $settings->repositoryUrl();
            if (!in_array($provider, ['manual','github','gitlab'], true)
                || !preg_match('~^(?:https://|git@)[a-zA-Z0-9.-]+[/:][a-zA-Z0-9_./-]+$~D', $repo)
                || ($provider !== 'manual' && !preg_match('~^(?:https://|git@)'.$provider.'\.com[/:]~D', $repo))
                || !preg_match('~^[a-zA-Z0-9_][a-zA-Z0-9_./-]{0,63}$~D', $branch) || str_contains($branch, '..')
                || ($secret !== '' && (strlen($secret) < 24 || strlen($secret) > 255))
                || ($auto && ($provider === 'manual' || ($secret === '' && ($changed || !$settings->webhookSecret()))))) {
                $this->addFlash('danger', 'Depo, dal ve webhook anahtarını kontrol edin.');
                return $this->listing($site);
            }
            if ($request->request->getBoolean('usePanelCredentials') && !$this->isGranted('ROLE_ADMIN')) {
                throw $this->createAccessDeniedException();
            }
            $settings->setProvider($provider);
            $settings->setRepositoryUrl($repo);
            if ($this->isGranted('ROLE_ADMIN')) {
                $enabled = $request->request->getBoolean('usePanelCredentials');
                if ($enabled && !$settings->supportsPanelCredentials()) {
                    $this->addFlash('danger', 'Panel bağlantısı için sağlayıcının HTTPS depo adresi gereklidir.');
                    return $this->listing($site);
                }
                $settings->setUsePanelCredentials($enabled);
            }
            $settings->setBranch($branch);
            $settings->setBuildCommand($request->request->getString('buildCommand'));
            $settings->setAutoDeployEnabled($auto);
            if ($secret !== '' || $changed) {
                $settings->setWebhookSecret($secret ?: null);
            }
            if ($request->request->getString('envVars') !== '') {
                $settings->setEnvVars($request->request->getString('envVars'));
            }

            $site->setDeploySettings($settings);
            $this->entityManager->persist($settings);
            $this->entityManager->flush();

            EventQueue::addEvent(EventQueue::EVENT_DOMAIN_UPDATE, $this->getUser(), ['domainName' => $domain, 'action' => 'deploy-repository']);
            $this->addFlash('success', 'Yayın ayarları kaydedildi.');

            return $this->listing($site);
        }

        $settings = $site->deploySettings();

        return new JsonResponse([
            'domainName' => $domain,
            'settings' => $settings ? $this->serializeSettings($settings) : null,
        ]);
    }

    /**
     * GitHub/GitLab PAT bağlama (git/{provider}/connect route'u GitController'dadır;
     * burada deploy settings bazlı bağlantı görünümü).
     */
    public function connect(): Response
    {
        return new JsonResponse([
            'githubConnected' => $this->gitHubClient->connected(),
            'gitlabConnected' => $this->gitLabClient->connected(),
        ]);
    }

    #[IsCsrfTokenValid(new Expression('request.getBaseUrl() ~ request.getPathInfo()'), tokenKey: '_csrf_token', methods: ['POST'])]
    public function run(Request $request, Domain $site): Response
    {
        $settings = $site->deploySettings();
        if (!$settings?->repositoryUrl()) {
            throw new BadRequestHttpException('Önce yayın deposunu yapılandırın.');
        }

        $input = $request->request;
        $mode = $input->getString('mode', 'manual');
        if (in_array($mode, ['last-commit', 'last-release'], true) && !$settings->usePanelCredentials()) {
            throw $this->createAccessDeniedException();
        }

        try {
            [$commit, $tag] = match ($mode) {
                'manual' => [null, null],
                'commit' => [$input->getString('commit'), null],
                'release' => [null, $input->getString('release')],
                'last-commit' => [$this->deployer->latestCommit($settings), null],
                'last-release' => [null, $this->deployer->latestRelease($settings)],
                default => throw new BadRequestHttpException('Geçersiz yayın modu.'),
            };
            if ($commit === '' || $tag === '') {
                throw new BadRequestHttpException('Yayın sürümü gerekli.');
            }

            $deployment = $this->deployer->deploy($site, 'manual', $commit, $tag);
            EventQueue::addEvent(EventQueue::EVENT_DEPLOY, $this->getUser(), [
                'domainName' => $site->getDomainName(),
                'mode' => $mode,
            ]);
            $type = $deployment->status() === Deployment::STATUS_SUCCESSFUL ? 'success' : 'danger';
            $this->addFlash($type, sprintf('Deploy finished: %s', $deployment->status()));
        } catch (BadRequestHttpException $error) {
            throw $error;
        } catch (\Exception) {
            $this->addFlash('danger', 'Yayın işlemi tamamlanamadı.');
        }

        return $this->listing($site);
    }

    private function listing(Domain $site): Response
    {
        return $this->redirectToRoute('panelix_domain_deploy', [
            'account' => $site->account()->uuid(),
            'domain' => $site->getDomainName(),
        ]);
    }

    public function history(Domain $site): Response
    {
        $domain = $site->getDomainName();
        $result = [];

        foreach ($site->deployments() as $deployment) {
            $result[] = [
                'uuid' => $deployment->uuid(),
                'status' => $deployment->status(),
                'trigger' => $deployment->trigger(),
                'commitHash' => $deployment->commitHash(),
                'commitMessage' => $deployment->commitMessage(),
                'releaseTag' => $deployment->releaseTag(),
                'createdAt' => $deployment->created()?->format(\DateTimeInterface::ATOM),
            ];
        }

        return new JsonResponse(['domainName' => $domain, 'deployments' => $result]);
    }

    /**
     * Deploy logları (belirli deployment çıktısı).
     */
    public function logs(Request $request, Domain $site, string $deployment): Response
    {
        $record = $this->entityManager->getRepository(Deployment::class)->findOneBy([
            'domain' => $site,
            'uuid' => Uuid::parse($deployment) ?? throw $this->createNotFoundException(),
        ]) ?? throw $this->createNotFoundException();

        if ($request->getPreferredFormat() !== 'json') {
            return $this->render('web/Domain/deploy_log.html.twig', ['domain' => $site, 'release' => $record]);
        }

        return new JsonResponse([
            'uuid' => $record->uuid(),
            'status' => $record->status(),
            'log' => $record->log(),
        ]);
    }

    /**
     * GitHub/GitLab webhook (otomatik deploy).
     */
    public function webhook(Request $request, string $provider, string $key): Response
    {
        $key = Uuid::parse($key) ?? throw $this->createNotFoundException();
        $payload = $request->getContent();
        $settings = $this->entityManager->getRepository(DeploySettings::class)->findOneBy(['uuid' => $key]);
        if (!$settings?->domain()?->account() || !$settings->repositoryUrl() || !$settings->autoDeployEnabled() || $settings->provider() !== $provider
            || !$settings->webhookSecret() || strlen($payload) > 2097152) {
            return new JsonResponse(['error' => 'Webhook verification failed'], 403);
        }
        $secret = $settings->webhookSecret();
        $verified = match ($provider) {
            'github' => $this->gitHubClient->verifyWebhookSignature($payload, (string) $request->headers->get('X-Hub-Signature-256'), $secret),
            'gitlab' => $this->gitLabClient->verifyWebhookToken((string) $request->headers->get('X-Gitlab-Token'), $secret),
            default => false,
        };
        if (!$verified) {
            return new JsonResponse(['error' => 'Webhook verification failed'], 403);
        }
        $data = json_decode($payload, true);
        $repo = preg_replace('~^(?:https://|git@)(?:github|gitlab)\.com[/:]|\.git$~', '', $settings->repositoryUrl());
        $project = $provider === 'github' ? ($data['repository']['full_name'] ?? null) : ($data['project']['path_with_namespace'] ?? null);
        $event = $provider === 'github' ? $request->headers->get('X-GitHub-Event') === 'push' : $request->headers->get('X-Gitlab-Event') === 'Push Hook';
        if (!$event || $project !== $repo || ($data['ref'] ?? null) !== 'refs/heads/'.$settings->branch()
            || !is_string($data['after'] ?? null) || !preg_match('/^(?!0+$)[a-f0-9]{40}$/D', $data['after'])) {
            return new JsonResponse(['status' => 'ignored'], 202);
        }
        $deployment = $this->deployer->deploy($settings->domain(), 'webhook', $data['after']);

        return new JsonResponse([
            'deploymentUuid' => $deployment->uuid(),
            'status' => $deployment->status(),
        ]);
    }

    private function serializeSettings(DeploySettings $settings): array
    {
        return [
            'provider' => $settings->provider(),
            'repositoryUrl' => $settings->repositoryUrl(),
            'branch' => $settings->branch(),
            'autoDeployEnabled' => $settings->autoDeployEnabled(),
            'buildCommand' => $settings->buildCommand(),
            'releaseDirectory' => $settings->releaseDirectory(),
            'envVars' => null,
        ];
    }
}
