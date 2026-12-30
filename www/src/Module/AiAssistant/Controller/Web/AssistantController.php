<?php

declare(strict_types=1);

namespace App\Module\AiAssistant\Controller\Web;

use App\Module\AiAssistant\Action\PanelActions;
use App\Module\AiAssistant\Capability\Diagnostics\SiteReview;
use App\Module\AiAssistant\Capability\LocalCommands;
use App\Module\AiAssistant\Chat\Store;
use App\Module\AiAssistant\Provider\Gateway;
use App\Module\AiAssistant\Provider\Requests;
use App\Module\AiAssistant\Security\Access;
use App\Module\AiAssistant\Security\Ledger;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Uid\Uuid;

final class AssistantController extends AbstractController
{
    #[Route('/assistant', name: 'panelix_assistant', methods: ['GET', 'POST'])]
    #[IsCsrfTokenValid('assistant', tokenKey: '_csrf_token', methods: ['POST'])]
    public function index(Request $request, Access $access, Ledger $ledger, Requests $requests, Store $store, SiteReview $review, PanelActions $actions, Gateway $gateway, RateLimiterFactory $assistantLimiter): Response
    {
        $user = $this->getUser();
        $scope = $access->scope($user) ?? throw $this->createAccessDeniedException();
        $sites = $review->visible($user);
        $id = $request->query->getString('chat');
        $chat = $id === '' ? null : $store->chat($scope, $id);
        $post = $request->request;
        $draft = '';
        $error = null;
        $action = null;
        $selected = $chat['provider'] ?? $post->getString('provider', $request->query->getString('provider'));
        if ($request->isMethod('POST')) {
            $action = $post->getString('action');
            try {
                if ($action === 'send') {
                    $draft = trim($post->getString('message'));
                }
                if (in_array($action, ['apply', 'preview'], true)) {
                    $messages = $chat['history'] ?? [];
                    $last = array_key_last($messages);
                    $plan = $messages[$last]['plan'] ?? null;
                    if (!$plan || $plan['expires'] < time() || $post->getInt('revision') !== (int) $chat['revision']
                        || !$this->isCsrfTokenValid('plan:'.$id.':'.$chat['revision'], $post->getString('approval'))) {
                        throw new \DomainException('Onay artık geçerli değil. Sohbeti yenileyin.');
                    }
                    $target = $post->getString('target');
                    $provider = $store->provider($scope, $plan['providerId'] ?? $selected);
                    $approval = $id.':'.$chat['revision'];
                    if (!isset($plan['high'])) {
                        throw new \DomainException('Planı yeniden oluşturun.');
                    }
                    if ($action === 'preview') {
                        $check = $ledger->begin($scope, $provider, $id, 'preview', $target, $approval, ['steps' => array_column($plan['steps'], 'op')]);
                        try {
                            $messages[$last]['plan'] = $actions->preview($plan, $target, $sites, $user);
                            $ledger->finish($check, 'ok');
                        } catch (\Throwable $e) {
                            $ledger->finish($check, 'error', 'Önizleme başarısız.');
                            throw $e;
                        }
                        $store->save($scope, $selected, $id, $chat['revision'], $messages);
                        return $this->redirectToRoute('panelix_assistant', ['chat' => $id], 303);
                    }
                    if (($plan['previewRequired'] && !isset($plan['confirmedTarget']))
                        || ($plan['high'] && $post->getString('confirmRisk') !== 'ONAY')
                        || (isset($plan['samples']) && !$post->all('samples'))) {
                        throw new \DomainException('Önizleme ve ek onay adımlarını tamamlayın.');
                    }
                    if ($plan['password'] && !\App\Shared\Security\Credentials::valid($post->getString('secret'), 12)) {
                        throw new \DomainException('12–72 bayt arasında yeni parola girin.');
                    }
                    if (isset($plan['samples']) && !$assistantLimiter->create($scope)->consume()->isAccepted()) {
                        throw new \DomainException('İstek sınırına ulaşıldı.');
                    }
                    // Claim exactly this encrypted plan before any side effects, even on concurrent submits.
                    foreach ($plan['snapshots'] ?? [] as $index => $snapshot) {
                        if (in_array($plan['steps'][$index]['op'], ['edit', 'deleteFile'], true)) {
                            $messages[$last]['copies'][] = ['path' => $snapshot['path'], 'before' => $snapshot['before']];
                        }
                    }
                    unset($messages[$last]['plan']);
                    $messages[$last]['content'] = str_replace('Onay bekleyen işlemler', 'Onaylanan işlemler', $messages[$last]['content']);
                    $store->save($scope, $selected, $id, $chat['revision'], $messages);
                    try {
                        $result = $actions->execute($plan, $target, $sites, $user, $provider, $id, $approval,
                            $post->getString('secret'), $post->all('samples'), $post->getBoolean('rollback'));
                    } catch (\DomainException $e) {
                        $blocked = $ledger->begin($scope, $provider, $id, 'denied', $target, $approval, ['steps' => array_column($plan['steps'], 'op')]);
                        $ledger->finish($blocked, 'denied', 'Yetki veya hedef doğrulanamadı.');
                        $result = ['role' => 'assistant', 'failed' => true, 'local' => true, 'content' => $e->getMessage()];
                    }
                    $messages[] = $result;
                    $store->save($scope, $selected, $id, $chat['revision'] + 1, $messages);
                } elseif ($action === 'limits') {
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
                    $newProvider = $store->connect($scope, $kind, $model, $label, compact('key', 'url'));
                    $this->addFlash('success', 'Bağlantı kaydedildi.');
                } elseif ($action === 'rotate') {
                    $provider = $store->provider($scope, $post->getString('provider'));
                    $key = trim($post->getString('key'));
                    $gateway->validate($provider['kind'], $provider['model'], $key, $provider['url']);
                    $store->rotate($scope, $provider['id'], $key);
                    $this->addFlash('success', 'API anahtarı güncellendi.');
                } elseif ($action === 'disconnect' || $action === 'delete') {
                    $store->delete($scope, $action === 'disconnect' ? $post->getString('provider') : $id, $action === 'disconnect');
                    $id = '';
                } elseif ($action === 'test' || $action === 'send') {
                    if (!$assistantLimiter->create($scope)->consume()->isAccepted()) {
                        throw new \DomainException('İstek sınırına ulaşıldı. Bir dakika bekleyin.');
                    }
                    $provider = $store->provider($scope, $action === 'test' ? $post->getString('provider') : $selected);
                    if ($action === 'test') {
                        $requests->send($gateway, $scope, '', $provider, [['role' => 'user', 'content' => 'Reply only OK.']]);
                        $this->addFlash('success', 'Model yanıt verdi.');
                    } else {
                        $messages = $chat['history'] ?? [];
                        if ($draft === '' || mb_strlen($draft) > 8000 || count($messages) >= 100) {
                            throw new \DomainException('1–8000 karakter yazın. 50 yanıttan sonra yeni sohbet açın.');
                        }
                        if (!$chat && count($store->chats($scope)) >= 200) {
                            throw new \DomainException('200 sohbet sınırına ulaştınız. Eski bir sohbeti silin.');
                        }
                        $chatKey = $id ?: Uuid::v4()->toRfc4122();
                        $alternate = $post->getString('fallback');
                        $fallback = $alternate && $alternate !== $selected ? $store->provider($scope, $alternate) : null;
                        $siteId = $post->getString('site');
                        if ($siteId !== '' && !isset($sites[$siteId])) {
                            throw $this->createNotFoundException();
                        }
                        $effort = $post->getString('effort');
                        $previous = $messages ? $messages[array_key_last($messages)] : [];
                        $choice = $post->getString('review');
                        $local = null;
                        if ($siteId !== '' || !empty($previous['choose'])) {
                            $ledger->permit($scope, 'review');
                        }
                        if (!empty($previous['choose'])) {
                            if (!$choice) {
                                foreach ($sites as $candidate) {
                                    if (strcasecmp(trim($draft), $candidate->getDomainName()) === 0) {
                                        $choice = $candidate->uuid();
                                        break;
                                    }
                                }
                            }
                            if ($choice) {
                                $targets = $choice === 'all' ? $sites : [$choice => $sites[$choice] ?? throw $this->createNotFoundException()];
                                $local = $review->results($previous['choose'], $targets, $user);
                            }
                        }
                        if ($choice !== '' && !$local) {
                            throw new \DomainException('Site seçimi artık geçerli değil. Sohbeti yenileyin.');
                        }
                        if (!$local && str_starts_with(trim($draft), '/')) {
                            $ledger->permit($scope, 'review');
                            $local = LocalCommands::run($draft, $sites, $user, $actions, $review);
                        }
                        $local ??= $actions->landing($draft, $sites, $siteId, $user);
                        $messages[] = ['role' => 'user', 'content' => $draft, 'local' => $local !== null];
                        $complete = function (?callable $emit = null) use ($requests, $ledger, $chatKey, $fallback, $local, $messages, $siteId, $sites, $provider,
                            $review, $actions, $draft, $previous, $user, $gateway, $effort, $store, $scope, $selected, $id, $chat): array {
                            $reply = $local;
                            if (!$reply) {
                                $public = array_filter($messages, static fn ($m) => empty($m['local']));
                                $context = array_map(static fn ($m) => ['role' => $m['role'], 'content' => $m['content']], array_slice($public, -13));
                                if ($siteId !== '') {
                                    $context[array_key_last($context)]['content'] .= "\n\n".json_encode($review->summary($sites[$siteId]), JSON_THROW_ON_ERROR);
                                }
                                if (isset($previous['tool'])) {
                                    $context[array_key_last($context)]['content'] .= "\nPrevious local Panelix tool: ".$previous['tool'];
                                }
                                [$answer, $used] = $requests->send($gateway, $scope, $chatKey, $provider, $context, $effort, $emit, $fallback);
                                $target = $siteId;
                                if (!$target && isset($previous['tool'], $sites[$previous['site'] ?? ''])
                                    && !str_contains($answer, ':all]') && !str_contains($draft, '.')) {
                                    $target = $previous['site'];
                                }
                                $reply = $actions->plan($answer, $draft, $sites, $siteId, $user);
                                if (!$reply) {
                                    $ledger->permit($scope, 'review');
                                    $reply = $review->resolve($answer, $draft, $sites, $target, $user);
                                }
                                if ($used['id'] !== $provider['id']) {
                                    $reply['fallback'] = $used['label'].' · '.$used['model'];
                                }
                                if (!empty($reply['local'])) {
                                    $messages[array_key_last($messages)]['local'] = true;
                                }
                            }
                            if (isset($reply['change'])) {
                                $change = $reply['change'];
                                $command = ['op' => 'setting', 'name' => $change['field'], 'type' => $change['value'] ? 'on' : 'off'];
                                $reply = $actions->plan('[PANELIX:plan]'.json_encode([$command]), '', $sites, $reply['site'], $user);
                            }
                            if (isset($reply['plan'])) {
                                $reply['plan']['providerId'] = $used['id'] ?? $provider['id'];
                            }
                            if (isset($reply['tool']) && !isset($reply['choose'])) {
                                $audit = $ledger->begin($scope, $provider, $chatKey, 'review', $reply['site'] ?? '', 'read',
                                    ['tool' => $reply['tool']]);
                                $ledger->finish($audit, 'ok');
                            }
                            $messages[] = ['role' => 'assistant', 'effort' => $effort] + $reply;
                            $saved = $store->save($scope, $selected, $id, $chat['revision'] ?? 0, $messages, $chatKey);

                            return ['chat' => $saved, 'answer' => $reply['content']];
                        };
                        if ($request->headers->get('Accept') === 'application/x-ndjson') {
                            return $this->streamReply($complete);
                        }
                        $id = $complete()['chat'];
                    }
                } else {
                    throw $this->createNotFoundException();
                }

                $params = $id ? ['chat' => $id] : [];
                if (!$id && isset($newProvider)) {
                    $params['provider'] = $newProvider;
                }

                return $this->redirectToRoute('panelix_assistant', $params, 303);
            } catch (\DomainException $e) {
                $error = $e->getMessage();
            }
        }

        $providers = $store->providers($scope);
        foreach ($providers as $index => $entry) {
            $providers[$index]['limits'] = json_decode($entry['preferences'], true);
            $kind = Gateway::providerName($entry['kind']);
            $providers[$index]['kind'] = $kind;
            $providers[$index]['effort'] = Gateway::supportsEffort($kind, $entry['model']);
            if ($entry['label'] === $entry['kind']) {
                $providers[$index]['label'] = $kind;
            }
        }

        return $this->render('web/AiAssistant/index.html.twig', [
            'commands' => LocalCommands::LABELS,
            'aiLimits' => Ledger::LIMITS, 'activity' => $ledger->report($scope, true),
            'revision' => $chat['revision'] ?? 0,
            'assistantOwners' => ($chat && ($chat['history'][array_key_last($chat['history'])]['plan']['target'] ?? '') === 'account')
                ? $actions->owners($user) : [],
            'assistantBuild' => substr(hash('sha256', hash_file('sha256', __DIR__.'/../../../../../public/assets/js/assistant.js')
                .hash_file('sha256', __DIR__.'/../../../../../public/assets/assistant.css')), 0, 14),
            'assistantError' => $error, 'connectionError' => $error && in_array($action, ['connect', 'rotate', 'test'], true),
            'models' => Gateway::MODELS, 'providers' => $providers,
            'effort' => $post->getString('effort', $chat ? $chat['history'][array_key_last($chat['history'])]['effort'] ?? '' : ''),
            'chats' => $store->chats($scope), 'messages' => $chat['history'] ?? [],
            'chatId' => $id, 'selected' => $selected, 'sites' => $sites, 'draft' => $draft,
        ], new Response(headers: ['Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer']));
    }

    private function streamReply(callable $complete): StreamedResponse
    {
        return new StreamedResponse(static function () use ($complete): void {
            $write = static function (array $event): void {
                echo json_encode($event, JSON_THROW_ON_ERROR)."\n";
                if (ob_get_level() && (ob_get_status()['flags'] & PHP_OUTPUT_HANDLER_FLUSHABLE)) {
                    ob_flush();
                }
                flush();
            };
            try {
                $write($complete(static fn (string $text) => $write(['delta' => $text])));
            } catch (\DomainException $e) {
                $write(['error' => $e->getMessage()]);
            } catch (\Throwable) {
                $write(['error' => 'Yanıt kaydedilemedi. Sohbeti yenileyin.']);
            }
        }, 200, ['Content-Type' => 'application/x-ndjson', 'Cache-Control' => 'private, no-store', 'X-Accel-Buffering' => 'no']);
    }
}
