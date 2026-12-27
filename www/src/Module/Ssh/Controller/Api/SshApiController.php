<?php

declare(strict_types=1);

namespace App\Module\Ssh\Controller\Api;

use App\Module\Account\Service\Accounts;
use App\Module\Panel\Service\EventQueue;
use App\Module\Ssh\Service\Users;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * SSH user API endpoint'leri.
 * ApiTokenAuthenticator (X-API-KEY) ile korunur (security.yaml ^/api firewall).
 */
#[Route('/api')]
final class SshApiController extends AbstractController
{
    public function __construct(
        private readonly TranslatorInterface $translator,
        private readonly Users $users,
    ) {
    }

    #[Route('/ssh/users', name: 'api_ssh_users_list', methods: ['GET'])]
    public function sshUsersList(): JsonResponse
    {
        $result = [];

        foreach ($this->users->list() as $sshUser) {
            $result[] = [
                'uuid' => $sshUser->uuid(),
                'accountUuid' => $sshUser->account()?->uuid(),
                'userName' => $sshUser->user(),
                'account' => $sshUser->account()?->name(),
                'home' => $sshUser->home(),
            ];
        }

        return $this->json(['sshUsers' => $result]);
    }

    #[Route('/ssh/users', name: 'api_ssh_users_add', methods: ['POST'])]
    public function sshUsersAdd(Request $request, Accounts $accounts): JsonResponse
    {
        $data = $request->toArray();

        $accountUuid = $data['accountUuid'] ?? null;
        if (!is_string($accountUuid)) {
            throw new HttpException(400, $this->translator->trans('Geçerli bir accountUuid gereklidir'));
        }

        $account = $accounts->find($accountUuid);

        if ($account === null) {
            throw new HttpException(400, $this->translator->trans('accountUuid geçersiz veya bulunamadı'));
        }

        $userName = $data['userName'] ?? null;
        $password = $data['password'] ?? null;

        $keys = $data['sshKeys'] ?? null;
        if (($keys !== null && !is_string($keys)) || ($password !== null && !is_string($password))) {
            throw new HttpException(400, $this->translator->trans('sshKeys ve password metin olmalıdır'));
        }

        if (!is_string($userName) || $userName === '') {
            throw new HttpException(400, $this->translator->trans('userName gereklidir'));
        }

        try {
            $sshUser = $this->users->create($account, $userName, $password, $keys);
        } catch (\InvalidArgumentException $error) {
            throw new HttpException(400, $this->translator->trans('Geçersiz SSH kullanıcı bilgileri'), $error);
        } catch (\DomainException $error) {
            throw new HttpException(409, $this->translator->trans('SSH kullanıcısı zaten var'), $error);
        }

        EventQueue::addEvent(EventQueue::EVENT_SSH_USER_ADD, null, ['userName' => $userName, 'api' => true]);

        return $this->json(['uuid' => $sshUser->uuid(), 'userName' => $userName, 'home' => $sshUser->home()], 201);
    }

    #[Route('/ssh/users/{user}', name: 'api_ssh_users_delete', requirements: ['user' => Requirement::UUID_V4], methods: ['DELETE'])]
    public function sshUsersDelete(string $user): JsonResponse
    {
        $sshUser = $this->users->find($user, null) ?? throw $this->createNotFoundException();
        $this->users->delete($sshUser);

        EventQueue::addEvent(EventQueue::EVENT_SSH_USER_DELETE, null, ['userName' => $sshUser->user(), 'api' => true]);

        return $this->json(['status' => 'deleted']);
    }
}
