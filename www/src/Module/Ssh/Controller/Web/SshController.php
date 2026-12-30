<?php

declare(strict_types=1);

namespace App\Module\Ssh\Controller\Web;

use App\Module\Panel\Service\EventQueue;
use App\Module\Site\Entity\Domain;
use App\Module\Ssh\Entity\SshUser;
use App\Module\Ssh\Service\SiteKeys;
use App\Module\Ssh\Service\Users;
use App\Shared\System\Command;
use App\Shared\System\CommandExecutor;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

final class SshController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly Users $users,
    ) {
    }

    public function users(Domain $site, CommandExecutor $commands): Response
    {
        $account = $site->account();

        return $this->render('web/Domain/ssh-users.html.twig', [
            'domain' => $site,
            'sshUsers' => $account !== null ? $account->sshUsers() : [],
            'ftpUsers' => $site->ftpUsers(),
            'protocols' => $this->protocolStatus($commands),
            'transferHost' => trim((string) @file_get_contents('/etc/pure-ftpd/panelix-host')) ?: $site->getDomainName(),
        ]);
    }

    #[IsCsrfTokenValid(new Expression('request.getBaseUrl() ~ request.getPathInfo()'), tokenKey: '_csrf_token', methods: ['POST'])]
    public function newSshUser(Request $request, Domain $site): Response
    {
        $account = $site->account();

        $userName = $request->request->getString('userName');
        $password = $request->request->getString('password');
        $sshKeys = $request->request->getString('sshKeys');

        if ($account === null) {
            throw new \RuntimeException('Domain has no account');
        }

        if ($userName === '' || ($password === '' && $sshKeys === '')) {
            $this->addFlash('danger', 'Kullanıcı adı ve parola veya SSH anahtarı gerekli');

            return $this->listing($site, $request->request->getString('protocol'));
        }

        try {
            $this->users->create($account, $userName, $password, $sshKeys);
        } catch (\InvalidArgumentException) {
            $this->addFlash('danger', 'Geçersiz SSH kullanıcı bilgileri.');

            return $this->listing($site, $request->request->getString('protocol'));
        } catch (\DomainException) {
            $this->addFlash('danger', 'SSH kullanıcısı zaten var');

            return $this->listing($site, $request->request->getString('protocol'));
        } catch (\Exception) {
            $this->addFlash('danger', 'SSH kullanıcı işlemi uygulanamadı.');

            return $this->listing($site, $request->request->getString('protocol'));
        }

        EventQueue::addEvent(EventQueue::EVENT_SSH_USER_ADD, $this->getUser(), ['account' => $account->name(), 'userName' => $userName]);
        $this->addFlash('success', 'SSH kullanıcısı oluşturuldu');

        return $this->listing($site, $request->request->getString('protocol'));
    }

    #[IsCsrfTokenValid(new Expression('request.getBaseUrl() ~ request.getPathInfo()'), tokenKey: '_csrf_token', methods: ['POST'])]
    public function editSshUser(Request $request, Domain $site, string $user): Response
    {
        $sshUser = $this->user($site, $user);
        $keys = $request->request->getString('sshKeys');
        $password = $request->request->getString('password');
        try {
            if (!$this->users->update($sshUser, $keys, $password)) {
                return $this->listing($site);
            }
        } catch (\Exception) {
            $this->addFlash('danger', 'SSH kullanıcısı güncellenemedi.');

            return $this->listing($site);
        }

        EventQueue::addEvent(EventQueue::EVENT_SSH_USER_ADD, $this->getUser(), ['userName' => $sshUser->user(), 'action' => 'edit']);
        $this->addFlash('success', 'SSH kullanıcısı güncellendi');

        return $this->listing($site);
    }

    #[IsCsrfTokenValid(new Expression('request.getBaseUrl() ~ request.getPathInfo()'), tokenKey: '_csrf_token', methods: ['POST'])]
    public function deleteSshUser(Domain $site, string $user): Response
    {
        $sshUser = $this->user($site, $user);

        try {
            $this->users->delete($sshUser);
        } catch (\Exception) {
            $this->addFlash('danger', 'SSH kullanıcısı silinemedi.');

            return $this->listing($site);
        }

        EventQueue::addEvent(EventQueue::EVENT_SSH_USER_DELETE, $this->getUser(), ['userName' => $sshUser->user()]);
        $this->addFlash('success', 'SSH kullanıcısı silindi');

        return $this->listing($site);
    }

    public function sshKeys(Domain $site, CommandExecutor $commands): Response
    {
        return $this->users($site, $commands);
    }

    /** SSH socket activation is also a valid running SSH/SFTP endpoint. */
    private function protocolStatus(CommandExecutor $commands): array
    {
        $command = new Command();
        $command->setName('SiteTransferStatus');
        $command->setCommand('/usr/bin/systemctl show --no-pager --property=Id,LoadState,ActiveState ssh.service ssh.socket pure-ftpd.service');
        try {
            $commands->execute($command, 3);
        } catch (\Exception) {
            return [];
        }

        $units = [];
        foreach (preg_split('/\R\R/', trim((string) $command->output())) as $block) {
            $values = [];
            foreach (preg_split('/\R/', $block) as $line) {
                if (str_contains($line, '=')) {
                    [$name, $value] = explode('=', $line, 2);
                    $values[$name] = $value;
                }
            }
            if (isset($values['Id'], $values['ActiveState']) && ($values['LoadState'] ?? '') === 'loaded') {
                $units[$values['Id']] = $values['ActiveState'] === 'active';
            }
        }

        $ssh = array_intersect_key($units, ['ssh.service' => true, 'ssh.socket' => true]);

        return ['ssh' => $ssh ? in_array(true, $ssh, true) : null, 'ftp' => $units['pure-ftpd.service'] ?? null];
    }

    public function addSshKey(Request $request, Domain $site, SiteKeys $keys): Response
    {
        $domain = $site->getDomainName();
        if (!$this->isCsrfTokenValid('site-key-'.$domain, $request->request->getString('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }

        return $this->changeKey($request, $site, $keys, false);
    }

    #[IsCsrfTokenValid(new Expression('request.getBaseUrl() ~ request.getPathInfo()'), tokenKey: '_csrf_token', methods: ['POST'])]
    public function deleteSshKey(Request $request, Domain $site, SiteKeys $keys): Response
    {
        return $this->changeKey($request, $site, $keys, true);
    }

    private function changeKey(Request $request, Domain $domain, SiteKeys $keys, bool $delete): Response
    {
        $domainName = $domain->getDomainName();
        $before = SiteKeys::lines($domain->keys());
        $key = $request->request->getString('key');
        $index = array_search(trim($key), $before, true);
        if ($delete && false === $index) {
            throw $this->createNotFoundException();
        }
        try {
            $after = $before;
            if (!$delete) {
                $after = $keys->append($before, $request->request->getString('name'), $key);
            } else {
                array_splice($after, $index, 1);
            }
            $keys->replace($domain, $before, $after);
            try {
                $domain->setSshKeys(implode("\n", $after));
                $this->entityManager->flush();
            } catch (\Throwable $e) {
                $keys->replace($domain, $after, $before);
                throw $e;
            }
            EventQueue::addEvent(EventQueue::EVENT_SSH_USER_ADD, $this->getUser(), ['domainName' => $domainName, 'action' => $delete ? 'ssh-key-delete' : 'ssh-key-add']);
            $this->addFlash('success', $delete ? 'SSH anahtarı silindi.' : 'SSH anahtarı eklendi.');
        } catch (\InvalidArgumentException $e) {
            $this->addFlash('danger', $e->getMessage());
        } catch (\Throwable) {
            $this->addFlash('danger', 'SSH anahtarı güncellenemedi. Anahtar dosyasını ve dizin izinlerini kontrol edin.');
        }

        return $this->listing($domain);
    }

    private function listing(Domain $site, string $protocol = 'ssh'): Response
    {
        return $this->redirectToRoute('panelix_domain_users', [
            'account' => $site->account()->uuid(),
            'domain' => $site->getDomainName(),
            '_fragment' => $protocol === 'sftp' ? 'sftp' : 'ssh',
        ]);
    }

    private function user(Domain $site, string $uuid): SshUser
    {
        $account = $site->account() ?? throw $this->createNotFoundException();

        return $this->users->find($uuid, $account) ?? throw $this->createNotFoundException();
    }
}
