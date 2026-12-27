<?php

declare(strict_types=1);

namespace App\Module\Panel\Controller\Web;

use App\Module\Backup\Entity\BackupTarget;
use App\Module\Cloudflare\Service\Cloudflare;
use App\Module\Deploy\GitHub\GitHubApiClient;
use App\Module\Deploy\GitLab\GitLabApiClient;
use App\Module\Panel\Service\ExternalConnections;
use App\Module\Panel\Service\Notifier;
use App\Module\Panel\Service\Settings;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

final class IntegrationsController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly Cloudflare $cloudflare,
        private readonly GitHubApiClient $gitHubClient,
        private readonly GitLabApiClient $gitLabClient,
        private readonly Settings $settings,
    ) {
    }

    #[IsCsrfTokenValid('integration-channel', tokenKey: '_csrf_token', methods: ['POST'])]
    public function index(Request $request, Notifier $notifier, ExternalConnections $connections): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        if ($request->isMethod('POST')) {
            $channel = $request->request->getString('channel');
            $action = $request->request->getString('action');
            if (!in_array($channel, ['slack', 'telegram', 'webhook', 'drive'], true) || !in_array($action, ['save', 'disconnect', 'test'], true)) {
                throw $this->createNotFoundException();
            }
            if (in_array($channel, ['webhook', 'drive'], true)) {
                try {
                    if ($action === 'save') {
                        $connections->configure($channel, trim($request->request->getString('name')),
                            trim($request->request->getString('target')), trim($request->request->getString('secret')));
                    } elseif ($action === 'disconnect') {
                        $connections->disconnect($channel);
                    } elseif ($channel === 'drive') {
                        $connections->drive();
                    } elseif (!$connections->webhook('Panelix', 'Deneme bildirimi', 'test')) {
                        throw new \RuntimeException();
                    }
                    $this->addFlash('success', match ($action) {
                        'save' => 'Bağlantı kaydedildi.', 'disconnect' => 'Bağlantı kesildi.', 'test' => 'Bağlantı doğrulandı.',
                    });
                } catch (\InvalidArgumentException $e) {
                    $this->addFlash('danger', $e->getMessage());
                } catch (\Throwable) {
                    $this->addFlash('danger', 'Bağlantı işlemi tamamlanamadı. Adresi ve yetkileri kontrol edin.');
                }

                return $this->redirectToRoute('panelix_integrations');
            }
            if ($action === 'test') {
                $ok = $notifier->testChannel($channel);
                $this->addFlash($ok ? 'success' : 'danger', $ok ? 'Deneme bildirimi gönderildi.' : 'Deneme bildirimi gönderilemedi.');
            } else {
                try {
                    $notifier->configureChannel($channel, $action === 'save' ? trim($request->request->getString('secret')) : null, trim($request->request->getString('chat')));
                    $this->addFlash('success', $action === 'save' ? 'Bildirim kanalı kaydedildi.' : 'Bağlantı kesildi.');
                } catch (\InvalidArgumentException $e) {
                    $this->addFlash('danger', 'Bağlantı bilgileri geçersiz. Kayıt değiştirilmedi.');
                }
            }

            return $this->redirectToRoute('panelix_integrations');
        }
        $storage = ['s3' => [], 'r2' => []];
        foreach ($this->entityManager->getRepository(BackupTarget::class)->findAll() as $target) {
            if ($target->kind() === 'S3') {
                $host = parse_url($target->formValues()['s3Endpoint'] ?? '', PHP_URL_HOST);
                $kind = str_ends_with(strtolower((string) $host), '.r2.cloudflarestorage.com') ? 'r2' : 's3';
                $storage[$kind][] = $target->name;
            }
        }

        return $this->render('web/Panel/integrations.html.twig', [
            'cloudflareConnected' => $this->cloudflare->connected(),
            'githubConnected' => $this->gitHubClient->connected(),
            'gitlabConnected' => $this->gitLabClient->connected(),
            'channels' => $notifier->channelStatus(),
            'external' => $connections->labels(),
            'relayHost' => $this->settings->get('relay_host'),
            'storage' => $storage,
        ]);
    }
}
