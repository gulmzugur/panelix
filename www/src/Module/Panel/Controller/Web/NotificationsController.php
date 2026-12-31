<?php

declare(strict_types=1);

namespace App\Module\Panel\Controller\Web;

use App\Module\Panel\Service\ReleaseState;
use App\Module\Panel\Entity\User;
use App\Module\Panel\Service\Notifications;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

#[IsCsrfTokenValid(new Expression('request.getBaseUrl() ~ request.getPathInfo()'), tokenKey: '_token', methods: ['POST'])]
final class NotificationsController extends AbstractController
{
    public function __construct(private readonly Notifications $notifications)
    {
    }

    private function withLink(array $record): array
    {
        $route = Notifications::destination($record, $this->isGranted('ROLE_SUPER_ADMIN'));
        unset($record['source']);
        $record['url'] = $route ? $this->generateUrl($route, $route === 'panelix_settings' ? ['tab' => 'notifications'] : []) : null;

        return $record;
    }

    public function index(#[CurrentUser] User $user): Response
    {
        $records = $this->notifications->records($user);

        return $this->render('web/Panel/notifications.html.twig', [
            'notifications' => array_map($this->withLink(...), $records),
            'unread' => count($records) - array_sum(array_column($records, 'seen')),
        ]);
    }

    public function test(): JsonResponse
    {
        $this->denyAccessUnlessGranted('ROLE_SUPER_ADMIN');
        $this->notifications->sendTest();

        return $this->json(['sent' => true]);
    }

    public function ticket(#[CurrentUser] User $user): JsonResponse
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        $dir = (string) $this->getParameter('terminal.token_dir');
        $token = bin2hex(random_bytes(32));
        $claims = ['scope' => 'notifications', 'roles' => $user->getRoles(),
            'email' => $user->getUserIdentifier(), 'exp' => time() + 30];
        if ((!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir))
            || !@file_put_contents($dir.'/'.hash('sha256', $token).'.json', json_encode($claims, JSON_THROW_ON_ERROR))) {
            return $this->json([], 503);
        }

        return $this->json(['token' => $token], 200, ['Cache-Control' => 'private, no-store']);
    }

    public function unreadCount(#[CurrentUser] User $user): JsonResponse
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        return $this->json([
            'unread' => $this->notifications->unread($user),
            'latest' => ($latest = $this->notifications->latest()) ? $this->withLink($latest) : null,
            'release' => ReleaseState::current(),
        ], 200, ['Cache-Control' => 'private, no-store']);
    }

    public function read(#[CurrentUser] User $user, string $notification): Response
    {
        if (!$this->notifications->read($user, $notification)) {
            throw $this->createNotFoundException();
        }

        return $this->redirectToRoute('panelix_notifications');
    }

    public function readAll(#[CurrentUser] User $user): Response
    {
        $this->notifications->readAll($user);

        return $this->redirectToRoute('panelix_notifications');
    }
}
