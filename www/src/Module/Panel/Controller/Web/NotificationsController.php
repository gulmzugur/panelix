<?php

declare(strict_types=1);

namespace App\Module\Panel\Controller\Web;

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

    public function index(#[CurrentUser] User $user): Response
    {
        $records = $this->notifications->records($user);

        return $this->render('web/Panel/notifications.html.twig', [
            'notifications' => $records,
            'unread' => count($records) - array_sum(array_column($records, 'seen')),
        ]);
    }

    public function unreadCount(#[CurrentUser] User $user): JsonResponse
    {
        return $this->json(['unread' => $this->notifications->unread($user)]);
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
