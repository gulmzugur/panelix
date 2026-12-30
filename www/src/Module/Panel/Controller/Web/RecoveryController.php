<?php

declare(strict_types=1);

namespace App\Module\Panel\Controller\Web;

use App\Module\Account\Entity\AccountUser;
use App\Module\Panel\Entity\AccessCode;
use App\Module\Panel\Entity\User;
use App\Module\Panel\Service\PanelAddress;
use App\Shared\Security\Credentials;
use App\Shared\Security\UserProvider;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

final class RecoveryController extends AbstractController
{
    public function __construct(private readonly EntityManagerInterface $entities)
    {
    }

    public function forgot(
        Request $request,
        UserProvider $users,
        MailerInterface $mailer,
        LoggerInterface $logger,
        PanelAddress $address,
        #[Autowire(service: 'cache.app')] CacheItemPoolInterface $cache,
        #[Autowire('%env(default::DEFAULT_URI)%')] ?string $origin,
        #[Autowire('%env(default::PANELIX_RECOVERY_FROM)%')] ?string $sender = null,
    ): Response {
        $sent = $request->isMethod('POST');
        if ($sent) {
            $this->check($request, 'forgot');
            if ($active = $address->active()) {
                $hostOrigin = 'https://'.$active['host'];
                $origin = rtrim((string) $origin, '/') === $hostOrigin
                    ? $hostOrigin
                    : $hostOrigin.':'.$active['port'];
            }
            $email = Credentials::email($request->request->getString('email'));
            $allowed = true;
            foreach (['ip:'.$request->getClientIp() => 12, 'mail:'.$email => 3] as $key => $limit) {
                $item = $cache->getItem('recovery.'.hash('sha256', $key));
                if (!$item->isHit()) {
                    $item->expiresAfter(900);
                }
                $count = (int) $item->get() + 1;
                $cache->save($item->set($count));
                $allowed = $allowed && $count <= $limit;
            }
            if ($allowed && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $user = $users->findUser($email);
                if ($user && $user->enabled()) {
                    try {
                        if (!filter_var($origin, FILTER_VALIDATE_URL) || parse_url($origin, PHP_URL_SCHEME) !== 'https') {
                            throw new \RuntimeException();
                        }
                        $token = bin2hex(random_bytes(32));
                        $this->entities->persist(new AccessCode($user, $token, 'reset', time() + 1800));
                        $this->entities->flush();
                        $url = rtrim($origin, '/').$this->generateUrl('panelix_reset', ['token' => $token]);
                        $mailer->send((new Email())->from($sender ?: 'noreply@'.parse_url($origin, PHP_URL_HOST))->to($email)
                            ->subject('Panelix · Şifre yenileme')->text("30 dakika içinde şifrenizi yenileyin.\n".$url));
                    } catch (\Throwable) {
                        $logger->error('Panelix parola bağlantısı gönderilemedi. DEFAULT_URI ve posta ayarlarını kontrol edin.');
                    }
                }
            }
        }

        return $this->render('web/Security/forgot.html.twig', ['sent' => $sent]);
    }

    public function reset(Request $request, string $token): Response
    {
        $entry = $this->entities->find(AccessCode::class, hash('sha256', $token));
        if (!$entry || $entry->purpose !== 'reset' || $entry->expires <= time()) {
            throw $this->createNotFoundException();
        }
        [$type, $id] = explode(':', $entry->subject);
        $user = $this->entities->find($type === 'panel' ? User::class : AccountUser::class, $id);
        if (!$user?->enabled() || !hash_equals($entry->credential, hash('sha256', $user->email().':'.$user->getPassword()))) {
            throw $this->createNotFoundException();
        }
        $error = false;
        if ($request->isMethod('POST')) {
            $this->check($request, 'reset');
            $password = $request->request->getString('password');
            $error = !Credentials::valid($password, 12) || $password !== $request->request->getString('repeat');
            if (!$error) {
                $this->entities->wrapInTransaction(function () use ($entry, $password, $user): void {
                    $removed = $this->entities->getConnection()->delete('access_code', ['digest' => $entry->digest]);
                    if (!$removed) {
                        throw $this->createNotFoundException();
                    }
                    $this->entities->getConnection()->delete('access_code', ['purpose' => 'reset', 'subject' => $entry->subject]);
                    $user->setPassword(Credentials::hash($password, 12));
                });
                $request->getSession()->invalidate();

                return $this->redirectToRoute('panelix_login');
            }
        }

        $response = $this->render('web/Security/reset.html.twig', ['error' => $error]);
        $response->headers->set('Referrer-Policy', 'no-referrer');
        return $response;
    }

    public function locale(Request $request): Response
    {
        $this->check($request, 'locale');
        $locale = $request->request->getString('locale');
        if (!in_array($locale, ['tr', 'en'], true)) {
            throw $this->createNotFoundException();
        }
        $response = $this->redirectToRoute($this->getUser() ? 'panelix_profile' : 'panelix_login');
        $response->headers->setCookie(Cookie::create('panelix_locale', $locale, '+1 year'));
        return $response;
    }

    private function check(Request $request, string $purpose): void
    {
        if (!$this->isCsrfTokenValid($purpose, $request->request->getString('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }
    }
}
