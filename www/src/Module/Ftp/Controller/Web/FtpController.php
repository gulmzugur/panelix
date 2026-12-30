<?php

declare(strict_types=1);

namespace App\Module\Ftp\Controller\Web;

use App\Module\Ftp\Entity\FtpUser;
use App\Module\Ftp\Service\Users;
use App\Module\Panel\Service\EventQueue;
use App\Module\Site\Entity\Domain;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

#[IsCsrfTokenValid(new Expression('request.getBaseUrl() ~ request.getPathInfo()'), tokenKey: '_csrf_token', methods: ['POST'])]
final class FtpController extends AbstractController
{
    public function __construct(
        private readonly Users $users,
    ) {
    }

    public function newFtpUser(Request $request, Domain $site): Response
    {
        $domain = $site->getDomainName();
        $userName = $request->request->getString('userName');
        $password = $request->request->getString('password');
        $directory = $request->request->getString('directory');

        if ($userName === '' || $password === '') {
            $this->addFlash('danger', 'Kullanıcı adı ve parola gerekli');

            return $this->listing($site);
        }

        try {
            $this->users->create($site, $userName, $password, $directory, $request->request->getBoolean('isActive', true));
        } catch (\InvalidArgumentException) {
            $this->addFlash('danger', 'Geçersiz FTP kullanıcı bilgileri.');

            return $this->listing($site);
        } catch (\DomainException) {
            $this->addFlash('danger', 'FTP kullanıcısı zaten var');

            return $this->listing($site);
        } catch (\Exception) {
            $this->addFlash('danger', 'FTP kullanıcı işlemi uygulanamadı.');

            return $this->listing($site);
        }

        EventQueue::addEvent(EventQueue::EVENT_FTP_USER_ADD, $this->getUser(), ['domainName' => $domain, 'userName' => $userName]);
        $this->addFlash('success', 'FTP kullanıcısı oluşturuldu');

        return $this->listing($site);
    }

    public function editFtpUser(Request $request, Domain $site, string $user): Response
    {
        $ftpUser = $this->user($site, $user);
        $password = $request->request->getString('password');
        $directory = $request->request->getString('directory');
        try {
            if (!$this->users->update($ftpUser, $directory, $password)) {
                return $this->listing($site);
            }
        } catch (\Exception) {
            $this->addFlash('danger', 'FTP kullanıcısı güncellenemedi.');

            return $this->listing($site);
        }

        EventQueue::addEvent(EventQueue::EVENT_FTP_USER_ADD, $this->getUser(), ['userName' => $ftpUser->user(), 'action' => 'edit']);
        $this->addFlash('success', 'FTP kullanıcısı güncellendi');

        return $this->listing($site);
    }

    public function deleteFtpUser(Domain $site, string $user): Response
    {
        $ftpUser = $this->user($site, $user);

        try {
            $this->users->delete($ftpUser);
        } catch (\Exception) {
            $this->addFlash('danger', 'FTP kullanıcısı silinemedi.');

            return $this->listing($site);
        }

        EventQueue::addEvent(EventQueue::EVENT_FTP_USER_DELETE, $this->getUser(), ['userName' => $ftpUser->user()]);
        $this->addFlash('success', 'FTP kullanıcısı silindi');

        return $this->listing($site);
    }

    private function listing(Domain $site): Response
    {
        return $this->redirectToRoute('panelix_domain_users', [
            'account' => $site->account()->uuid(),
            'domain' => $site->getDomainName(), '_fragment' => 'ftp',
        ]);
    }

    private function user(Domain $site, string $uuid): FtpUser
    {
        return $this->users->find($uuid, $site) ?? throw $this->createNotFoundException();
    }
}
