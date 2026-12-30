<?php

declare(strict_types=1);

namespace App\Module\AiAssistant\Controller\Web;

use App\Module\AiAssistant\Action\Operations;
use App\Module\AiAssistant\Chat\Store;
use App\Module\AiAssistant\Provider\Gateway;
use App\Module\AiAssistant\Provider\Requests;
use App\Module\AiAssistant\Security\Access;
use App\Module\AiAssistant\Security\Ledger;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

final class AssistantSettingsController extends AbstractController
{
    #[Route('/assistant/settings', name: 'panelix_assistant_settings', methods: ['GET', 'POST'])]
    #[IsCsrfTokenValid('assistant', tokenKey: '_csrf_token', methods: ['POST'])]
    public function index(Request $request, Access $access, Ledger $ledger, Requests $requests,
        Store $store, Gateway $gateway, RateLimiterFactory $assistantLimiter): Response
    {
        $scope = $access->scope($this->getUser()) ?? throw $this->createAccessDeniedException();
        $tab = $request->query->getString('tab', 'connections');
        if (!in_array($tab, ['connections', 'usage', 'limits'], true)) {
            throw $this->createNotFoundException();
        }
        $post = $request->request;
        $error = null;
        $action = $post->getString('action');
        if ($request->isMethod('POST')) {
            $tab = $action === 'limits' ? 'limits' : 'connections';
            try {
                if ($action === 'limits') {
                    $connection = $store->provider($scope, $post->getString('provider'));
                    $ledger->configure($scope, $connection['id'], $post->all('limits'));
                    $this->addFlash('success', 'Kullanım sınırları kaydedildi.');
                } elseif ($action === 'connect') {
                    $kind = Gateway::providerName($post->getString('kind'));
                    $model = trim($post->getString('model'));
                    $key = trim($post->getString('key'));
                    $url = $kind === 'Custom API' ? trim($post->getString('url')) : '';
                    $label = trim($post->getString('label')) ?: $kind;
                    if (mb_strlen($label) > 64 || count($store->providers($scope)) >= 20) {
                        throw new \DomainException('En fazla 20 bağlantı ve 64 karakterlik ad kullanın.');
                    }
                    $gateway->validate($kind, $model, $key, $url);
                    $store->connect($scope, $kind, $model, $label, compact('key', 'url'));
                    $this->addFlash('success', 'Bağlantı kaydedildi.');
                } elseif ($action === 'rotate') {
                    $provider = $store->provider($scope, $post->getString('provider'));
                    $key = trim($post->getString('key'));
                    $gateway->validate($provider['kind'], $provider['model'], $key, $provider['url']);
                    $store->rotate($scope, $provider['id'], $key);
                    $this->addFlash('success', 'API anahtarı güncellendi.');
                } elseif ($action === 'disconnect') {
                    $store->delete($scope, $post->getString('provider'), true);
                    $this->addFlash('success', 'Bağlantı ve bağlı sohbetler silindi.');
                } elseif ($action === 'test') {
                    if (!$assistantLimiter->create($scope)->consume()->isAccepted()) {
                        throw new \DomainException('İstek sınırına ulaşıldı. Bir dakika bekleyin.');
                    }
                    $provider = $store->provider($scope, $post->getString('provider'));
                    $requests->send($gateway, $scope, '', $provider, [['role' => 'user', 'content' => 'Reply only OK.']]);
                    $this->addFlash('success', 'Model yanıt verdi.');
                } else {
                    throw $this->createNotFoundException();
                }

                return $this->redirectToRoute('panelix_assistant_settings', ['tab' => $tab], 303);
            } catch (\DomainException $exception) {
                $error = $exception->getMessage();
            }
        }

        $providers = [];
        foreach ($store->providers($scope) as $entry) {
            $entry['limits'] = json_decode($entry['preferences'], true);
            $kind = Gateway::providerName($entry['kind']);
            if ($entry['label'] === $entry['kind']) {
                $entry['label'] = $kind;
            }
            $entry['kind'] = $kind;
            $providers[$entry['id']] = $entry;
        }

        return $this->render('web/AiAssistant/settings.html.twig', [
            'tab' => $tab, 'providers' => $providers, 'models' => Gateway::MODELS,
            'aiLimits' => Ledger::LIMITS, 'assistantError' => $error,
            'activity' => $tab === 'usage' ? $ledger->report($scope, true) : null,
            'actions' => Operations::LABELS + [
                'preview' => 'Önizleme', 'review' => 'İnceleme', 'denied' => 'Yetki kontrolü',
                'backup' => 'Yedekleme', 'verify' => 'Yedek doğrulama', 'site' => 'Site oluşturma',
                'page' => 'Sayfa oluşturma', 'file' => 'Dosya oluşturma', 'folder' => 'Klasör oluşturma',
                'subdomain' => 'Alt alan', 'database' => 'Veritabanı', 'optimize' => 'Veritabanı bakımı', 'service' => 'Servis',
            ],
            'globalUsage' => str_starts_with($scope, 'root:'),
            'form' => $action === 'connect' ? ['kind' => $post->getString('kind'), 'model' => $post->getString('model'),
                'label' => $post->getString('label')] : [],
            'build' => substr(hash('sha256', hash_file('sha256', __DIR__.'/../../../../../public/assets/js/assistant-settings.js')
                .hash_file('sha256', __DIR__.'/../../../../../public/assets/assistant-settings.css')), 0, 14),
        ], new Response(headers: ['Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer']));
    }
}
