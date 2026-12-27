<?php

declare(strict_types=1);

namespace App\Module\Ftp\Controller\Api;

use App\Module\Account\Service\Accounts;
use App\Module\Ftp\Service\Users;
use App\Module\Panel\Service\EventQueue;
use App\Module\Site\Entity\Domain;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * FTP user API endpoint'leri.
 * ApiTokenAuthenticator (X-API-KEY) ile korunur (security.yaml ^/api firewall).
 */
#[Route('/api')]
final class FtpApiController extends AbstractController
{
    public function __construct(
        private readonly TranslatorInterface $translator,
        private readonly EntityManagerInterface $entityManager,
        private readonly Users $users,
    ) {
    }

    #[Route('/ftp/users', name: 'api_ftp_users_list', methods: ['GET'])]
    public function ftpUsersList(): JsonResponse
    {
        $result = [];

        foreach ($this->users->list() as $ftpUser) {
            $result[] = [
                'uuid' => $ftpUser->uuid(),
                'userName' => $ftpUser->user(),
                'domain' => $ftpUser->domain()?->getDomainName(),
                'domainUuid' => $ftpUser->domain()?->uuid(),
                'accountUuid' => $ftpUser->domain()?->account()?->uuid(),
                'directory' => $ftpUser->directory(),
                'isActive' => $ftpUser->active(),
            ];
        }

        return $this->json(['ftpUsers' => $result]);
    }

    #[Route('/ftp/users', name: 'api_ftp_users_add', methods: ['POST'])]
    public function ftpUsersAdd(Request $request, Accounts $accounts): JsonResponse
    {
        $data = $request->toArray();

        $name = $data['domainName'] ?? null;
        if (!is_string($name) || $name === '') {
            throw new HttpException(400, $this->translator->trans('domainName gereklidir'));
        }

        if (array_key_exists('accountUuid', $data)) {
            if (!is_string($data['accountUuid'])) {
                throw new HttpException(400, $this->translator->trans('Geçersiz accountUuid'));
            }
            $domain = $accounts->findSite($data['accountUuid'], $name);
        } else {
            $domain = $this->entityManager->getRepository(Domain::class)->findOneBy(['domainName' => mb_strtolower($name)]);
        }

        if ($domain === null) {
            throw new HttpException(400, $this->translator->trans('Alan adı veya hesap geçersiz'));
        }

        $userName = $data['userName'] ?? null;
        $password = $data['password'] ?? null;

        $directory = $data['directory'] ?? '';
        if (!is_string($directory)) {
            throw new HttpException(400, $this->translator->trans('directory metin olmalıdır'));
        }

        if (!is_string($userName) || $userName === '' || !is_string($password) || $password === '') {
            throw new HttpException(400, $this->translator->trans('userName ve password gereklidir'));
        }

        try {
            $ftpUser = $this->users->create($domain, $userName, $password, $directory);
        } catch (\InvalidArgumentException $error) {
            throw new HttpException(400, $this->translator->trans('Geçersiz FTP kullanıcı bilgileri'), $error);
        } catch (\DomainException $error) {
            throw new HttpException(409, $this->translator->trans('FTP kullanıcısı zaten var'), $error);
        }

        EventQueue::addEvent(EventQueue::EVENT_FTP_USER_ADD, null, [
            'uuid' => $ftpUser->uuid(), 'account' => $domain->account()->uuid(), 'domain' => $domain->uuid(),
            'userName' => $userName, 'api' => true,
        ]);

        return $this->json(['uuid' => $ftpUser->uuid(), 'userName' => $userName, 'directory' => $ftpUser->directory()], 201);
    }

    #[Route('/ftp/users/{user}', name: 'api_ftp_users_delete', requirements: ['user' => Requirement::UUID_V4], methods: ['DELETE'])]
    public function ftpUsersDelete(string $user): JsonResponse
    {
        $ftpUser = $this->users->find($user, null) ?? throw $this->createNotFoundException();
        $site = $ftpUser->domain();
        $this->users->delete($ftpUser);

        EventQueue::addEvent(EventQueue::EVENT_FTP_USER_DELETE, null, [
            'uuid' => $ftpUser->uuid(), 'account' => $site?->account()?->uuid(), 'domain' => $site?->uuid(),
            'userName' => $ftpUser->user(), 'api' => true,
        ]);

        return $this->json(['status' => 'deleted']);
    }
}
