<?php

declare(strict_types=1);

namespace App\Module\Account\Controller\Web;

use App\Module\Account\Entity\Account;
use App\Module\Account\Entity\AccountUser;
use App\Module\Account\Service\Members;
use App\Module\Panel\Service\EventQueue;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final class MemberController extends AbstractController
{
    public function __construct(private readonly Members $members)
    {
    }

    public function index(Request $request, Account $owner): Response
    {
        if ($request->getPreferredFormat() !== 'json') {
            return $this->render('web/Account/users.html.twig', ['account' => $owner]);
        }

        $result = [];

        foreach ($owner->accountUsers() as $accountUser) {
            $result[] = [
                'uuid' => $accountUser->uuid(),
                'email' => $accountUser->email(),
                'firstName' => $accountUser->firstName(),
                'lastName' => $accountUser->lastName(),
                'role' => $accountUser->role(),
                'enabled' => $accountUser->enabled(),
                'lastLogin' => $accountUser->login()?->format('c'),
            ];
        }

        return new JsonResponse(['users' => $result]);
    }

    public function new(Request $request, Account $owner): Response
    {
        $this->authorize($request, $owner);
        $input = $request->request;
        try {
            $user = $this->members->add(
                $owner,
                $input->getString('role', AccountUser::ROLE_ADMIN),
                $input->getString('email'),
                $input->getString('firstName'),
                $input->getString('lastName'),
                $input->getString('password'),
            );
        } catch (\DomainException) {
            throw $this->createAccessDeniedException();
        } catch (\InvalidArgumentException $error) {
            return $this->error($owner, $error->getMessage());
        }

        return $this->success($owner, $user, 'new', 'Üye oluşturuldu.');
    }

    public function edit(Request $request, Account $owner, string $member): Response
    {
        $user = $this->member($request, $owner, $member);
        try {
            $this->members->role($user, $request->request->getString('role'));
        } catch (\DomainException) {
            throw $this->createAccessDeniedException();
        }

        return $this->success($owner, $user, 'edit', 'Üye rolü değiştirildi.');
    }

    public function status(Request $request, Account $owner, string $member, string $action): Response
    {
        $user = $this->member($request, $owner, $member);
        $enabled = match ($action) {
            'enable' => true,
            'disable' => false,
            default => throw $this->createNotFoundException(),
        };
        try {
            $this->members->status($user, $enabled);
        } catch (\DomainException) {
            throw $this->createAccessDeniedException();
        }

        return $this->success($owner, $user, $action, $user->enabled() ? 'Üye etkinleştirildi.' : 'Üye askıya alındı.');
    }

    public function delete(Request $request, Account $owner, string $member): Response
    {
        $user = $this->member($request, $owner, $member);
        if ($request->request->has('action')) {
            throw $this->createAccessDeniedException();
        }
        try {
            $this->members->delete($user);
        } catch (\DomainException) {
            throw $this->createAccessDeniedException();
        }

        return $this->success($owner, $user, 'delete', 'Üye silindi.');
    }

    public function reset(Request $request, Account $owner, string $member): Response
    {
        $user = $this->member($request, $owner, $member);
        try {
            $this->members->reset($user, $request->request->getString('password'));
        } catch (\InvalidArgumentException $error) {
            return $this->error($owner, $error->getMessage());
        }

        return $this->success($owner, $user, 'reset', 'Üye şifresi güncellendi.');
    }

    private function member(Request $request, Account $owner, string $uuid): AccountUser
    {
        $user = $this->members->find($owner, $uuid) ?? throw $this->createNotFoundException();
        $this->authorize($request, $owner, $user);

        return $user;
    }

    private function authorize(Request $request, Account $owner, ?AccountUser $user = null): void
    {
        $token = $request->attributes->getString('_route').'-'.$owner->uuid();
        if ($user) {
            $token .= '-'.$user->uuid();
        }

        if (!$this->isCsrfTokenValid($token, $request->request->getString('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }
    }

    private function success(Account $owner, AccountUser $user, string $action, string $message): Response
    {
        EventQueue::account(EventQueue::EVENT_ACCOUNT_UPDATE, $owner, $this->getUser(), [
            'action' => $action,
            'member' => $user->uuid(),
            'memberEmail' => $user->email(),
        ]);
        $this->addFlash('success', $message);

        return $this->redirectToRoute('panelix_account_users', ['account' => $owner->uuid()]);
    }

    private function error(Account $owner, string $message): Response
    {
        $this->addFlash('danger', $message);

        return $this->redirectToRoute('panelix_account_users', ['account' => $owner->uuid()]);
    }
}
