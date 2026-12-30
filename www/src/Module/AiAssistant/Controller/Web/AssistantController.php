<?php

declare(strict_types=1);

namespace App\Module\AiAssistant\Controller\Web;

use App\Module\AiAssistant\SiteReview;
use App\Module\AiAssistant\PanelActions;
use Symfony\Component\HttpFoundation\StreamedResponse;
use App\Module\AiAssistant\Access;
use App\Module\AiAssistant\Gateway;
use App\Module\AiAssistant\Store;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

final class AssistantController extends AbstractController
{
    #[Route('/assistant', name: 'panelix_assistant', methods: ['GET', 'POST'])]
    #[IsCsrfTokenValid('assistant', tokenKey: '_csrf_token', methods: ['POST'])]
    public function index(Request $request, Access $access, Store $store, SiteReview $review, PanelActions $actions, Gateway $gateway, RateLimiterFactory $assistantLimiter): Response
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
                if ($action === 'apply') {
                    $messages = $chat['history'] ?? [];
                    $last = array_key_last($messages);
                    $plan = $messages[$last]['plan'] ?? null;
                    if (!$plan || $plan['expires'] < time() || $post->getInt('revision') !== (int) $chat['revision']
                        || !$this->isCsrfTokenValid('plan:'.$id.':'.$chat['revision'], $post->getString('approval'))) {
                        throw new \DomainException('Onay artık geçerli değil. Sohbeti yenileyin.');
                    }
                    // Claim exactly this encrypted plan before any side effects, even on concurrent submits.
                    unset($messages[$last]['plan']);
                    $messages[$last]['content'] = str_replace('Onay bekleyen işlemler', 'Onaylanan işlemler', $messages[$last]['content']);
                    $store->save($scope, $selected, $id, $chat['revision'], $messages);
                    try {
                        $result = $actions->execute($plan, $post->getString('target'), $sites, $user);
                    } catch (\DomainException $e) {
                        $result = ['role' => 'assistant', 'local' => true, 'content' => $e->getMessage()];
                    }
                    $messages[] = $result;
                    $store->save($scope, $selected, $id, $chat['revision'] + 1, $messages);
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
                        $gateway->reply($provider, [['role' => 'user', 'content' => 'Reply only OK.']]);
                        $this->addFlash('success', 'Model yanıt verdi.');
                    } else {
                        $messages = $chat['history'] ?? [];
                        if ($draft === '' || mb_strlen($draft) > 8000 || count($messages) >= 100) {
                            throw new \DomainException('1–8000 karakter yazın. 50 yanıttan sonra yeni sohbet açın.');
                        }
                        if (!$chat && count($store->chats($scope)) >= 200) {
                            throw new \DomainException('200 sohbet sınırına ulaştınız. Eski bir sohbeti silin.');
                        }
                        $siteId = $post->getString('site');
                        if ($siteId !== '' && !isset($sites[$siteId])) {
                            throw $this->createNotFoundException();
                        }
                        $effort = $post->getString('effort');
                        $previous = $messages ? $messages[array_key_last($messages)] : [];
                        $choice = $post->getString('review');
                        $local = null;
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
                                $local = $review->results($previous['choose'], $targets);
                            }
                        }
                        if ($choice !== '' && !$local) {
                            throw new \DomainException('Site seçimi artık geçerli değil. Sohbeti yenileyin.');
                        }
                        $messages[] = ['role' => 'user', 'content' => $draft, 'local' => $local !== null];
                        $complete = function (?callable $emit = null) use ($local, $messages, $siteId, $sites, $provider,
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
                                $answer = $gateway->reply($provider, $context, $effort, $emit);
                                $target = $siteId;
                                if (!$target && isset($previous['tool'], $sites[$previous['site'] ?? ''])
                                    && !str_contains($answer, ':all]') && !str_contains($draft, '.')) {
                                    $target = $previous['site'];
                                }
                                $reply = $actions->plan($answer, $draft, $sites, $siteId, $user)
                                    ?? $review->resolve($answer, $draft, $sites, $target, $user);
                                if (!empty($reply['local'])) {
                                    $messages[array_key_last($messages)]['local'] = true;
                                }
                            }
                            $messages[] = ['role' => 'assistant', 'effort' => $effort] + $reply;
                            $saved = $store->save($scope, $selected, $id, $chat['revision'] ?? 0, $messages);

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
            $kind = Gateway::providerName($entry['kind']);
            $providers[$index]['kind'] = $kind;
            $providers[$index]['effort'] = Gateway::supportsEffort($kind, $entry['model']);
            if ($entry['label'] === $entry['kind']) {
                $providers[$index]['label'] = $kind;
            }
        }

        return $this->render('web/AiAssistant/index.html.twig', [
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
