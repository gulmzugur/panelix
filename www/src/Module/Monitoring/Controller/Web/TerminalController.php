<?php

declare(strict_types=1);

namespace App\Module\Monitoring\Controller\Web;

use App\Module\Site\Entity\Domain;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;

/**
 * Yöneticiler için 120 saniyelik, tek kullanımlık terminal bileti oluşturur.
 * Tarayıcı varsayılan olarak /terminal-ws adresine bağlanır.
 */
class TerminalController extends AbstractController
{
    public static function siteEnabled(Domain $site, \App\Module\Panel\Service\Settings $settings): bool
    {
        $allowed = json_decode($settings->get('terminal_access') ?? '[]', true);
        return is_array($allowed) && $site->account()?->active()
            && in_array('account:'.$site->account()->uuid(), $allowed, true)
            && in_array('site:'.$site->uuid(), $allowed, true);
    }

    public function index(\App\Module\Panel\Service\Settings $settings, ?Domain $site = null): Response
    {
        $user = $this->getUser();

        $admin = $this->isGranted('ROLE_ADMIN') || $this->isGranted('ROLE_SUPER_ADMIN');
        if (!$admin && (!$site || !($this->isGranted('ROLE_ACCOUNT_OWNER') || $this->isGranted('ROLE_ACCOUNT_ADMIN'))
            || !self::siteEnabled($site, $settings))) {
            throw $this->createAccessDeniedException();
        }
        if (null !== $site) {
            if (!preg_match('/^[a-z_][a-z0-9_-]{0,31}$/D', (string) $site->user()) || $site->user() === 'root') {
                throw $this->createAccessDeniedException();
            }
        }

        $wsUrl = $this->getParameter('terminal.ws_url');
        $wsToken = null;

        if (is_object($user) && method_exists($user, 'getRoles')) {
            $roles = (array)$user->getRoles();

            if ($admin || $site !== null) {
                $wsToken = bin2hex(random_bytes(32));
                $dir = (string)$this->getParameter('terminal.token_dir');

                if (!is_dir($dir)) {
                    @mkdir($dir, 0700, true);
                }

                $written = @file_put_contents(
                    $dir . '/' . hash('sha256', $wsToken) . '.json',
                    json_encode([
                        'email' => method_exists($user, 'getUserIdentifier') ? $user->getUserIdentifier() : '',
                        'roles' => array_values($roles),
                        'exp' => time() + 120,
                        'uses' => 1,
                        'scope' => $site ? 'site' : 'server',
                        'siteUser' => $site?->user(),
                        'home' => $site?->userHome(),
                    ], JSON_UNESCAPED_UNICODE)
                );
                if ($written === false) {
                    throw new \Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException();
                }
            }
        }

        return $this->render('web/Monitoring/terminal.html.twig', [
            'userEmail' => is_object($user) && method_exists($user, 'getUserIdentifier') ? $user->getUserIdentifier() : '',
            'wsUrl' => is_string($wsUrl) && $wsUrl !== '' ? $wsUrl : null,
            'wsToken' => $wsToken,
            'domain' => $site,
        ], new Response(headers: ['Cache-Control' => 'private, no-store']));
    }
}
