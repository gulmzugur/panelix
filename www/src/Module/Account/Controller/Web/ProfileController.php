<?php

declare(strict_types=1);

namespace App\Module\Account\Controller\Web;

use App\Module\Account\Entity\AccountUser;
use App\Module\Panel\Entity\AccessCode;
use App\Module\Panel\Entity\User;
use App\Module\Panel\Service\EventQueue;
use App\Shared\Security\Credentials;
use App\Shared\Security\Mfa;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final class ProfileController extends AbstractController
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    private function identity(): User|AccountUser
    {
        $user = $this->getUser();
        if (!$user instanceof User && !$user instanceof AccountUser) {
            throw $this->createAccessDeniedException();
        }

        return $user;
    }

    public function preferences(Request $request): Response
    {
        $data = $request->getPayload();
        if (!$this->isCsrfTokenValid('preferences', $data->getString('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }
        $user = $this->identity();
        $prefs = $user->preferences();
        foreach ([
            'dark' => [true, false], 'compact' => [true, false], 'systemTheme' => [true, false],
            'sidebar' => ['navy', 'blue', 'ice'], 'header' => ['auto', 'navy', 'ice'],
            'avatar' => ['initials', 'user', 'star', 'globe', 'bot', 'cat', 'bird', 'rabbit', 'rocket'], 'density' => ['normal', 'compact', 'relaxed'],
            'scale' => ['90', '100', '110', '125'], 'font' => ['0', '2', '4'],
        ] as $key => $values) {
            if ($data->has($key)) {
                if (!in_array($data->get($key), $values, true)) {
                    return $this->json(['error' => $key], 422);
                }
                $prefs[$key] = $data->get($key);
            }
        }
        if ($data->has('pins')) {
            $pins = $data->all('pins');
            $scope = $data->getString('scope');
            if (!preg_match('/^[a-z0-9_-]{1,48}$/iD', $scope) || count($pins) > 8
                || array_filter($pins, fn ($pin) => !is_string($pin) || strlen($pin) > 128)) {
                return $this->json(['error' => 'pins'], 422);
            }
            $prefs['pins'][$scope] = array_values($pins);
        }
        $user->setPreferences($prefs);
        $this->entityManager->flush();

        return $this->json(['saved' => true]);
    }

    public function index(Request $request, Mfa $mfa): Response
    {
        $user = $this->identity();

        if ($request->isMethod('GET') && $request->query->get('view') === 'directory') {
            return $this->render('web/Panel/directory.html.twig', [
                'heading' => 'Profil ve Tercihler',
                'description' => 'Ayrıntıları görmek için bir kayıt seçin.',
                'shortcuts' => [
                    [$user->firstName() ?: $user->email(), $user->email(), 'panelix_profile', [], '#appearance', 'Temayı değiştir'],
                    ['Tema', 'Açık / koyu görünüm', 'panelix_profile', [], '#appearance', 'Temayı değiştir'],
                ],
            ]);
        }

        if ($request->isMethod('POST') && $request->request->get('action') === 'identity') {
            if (!$this->isCsrfTokenValid('profile-identity', $request->request->getString('_csrf_token'))) {
                throw $this->createAccessDeniedException();
            }
            $first = trim($request->request->getString('firstName'));
            $last = trim($request->request->getString('lastName'));
            if (!preg_match('/^[\p{L}\p{M} .’\'-]{1,60}$/uD', $first) || !preg_match('/^[\p{L}\p{M} .’\'-]{1,60}$/uD', $last)
                || !preg_match('/\p{L}/u', $first) || !preg_match('/\p{L}/u', $last)) {
                $this->addFlash('danger', 'Ad ve soyad için en fazla 60 karakter kullanın.');
            } else {
                $user->setFirstName($first);
                $user->setLastName($last);
                $this->entityManager->flush();
                $this->addFlash('success', 'Ad ve soyad güncellendi.');
            }
            return $this->redirectToRoute('panelix_profile', ['_fragment' => 'appearance']);
        }

        if ($request->isMethod('POST') && $request->request->get('action') === 'disable-mfa') {
            if (!$user instanceof User || !$user->mfaEnabled() || !$user->mfaSecret()
                || !$this->isCsrfTokenValid('profile-disable-mfa', $request->request->getString('_csrf_token'))) {
                throw $this->createAccessDeniedException();
            }
            $code = $request->request->getString('code');
            if (!password_verify($request->request->getString('current'), (string) $user->getPassword())
                || !preg_match('/^[0-9]{6}$/D', $code) || !$mfa->verify($user->mfaSecret(), $code)) {
                return $this->render('web/Account/profile.html.twig', [
                    'panelUser' => $user, 'mfaError' => 'Parola veya doğrulama kodu geçersiz.',
                ], new Response(status: 422, headers: ['Cache-Control' => 'private, no-store']));
            }
            $this->entityManager->wrapInTransaction(function () use ($user): void {
                $user->setMfaEnabled(false);
                $user->setMfaSecret(null);
                $user->setUsesSoftwareToken(false);
                $this->entityManager->getConnection()->delete('access_code', [
                    'purpose' => 'mfa', 'subject' => AccessCode::subject($user),
                ]);
            });
            EventQueue::addEvent(EventQueue::EVENT_MFA_DISABLE, $user);
            $request->getSession()->remove('mfa_setup_'.$user->id());
            $request->getSession()->remove('mfaAuthenticated');
            $request->getSession()->migrate(true);
            $this->addFlash('success', 'İki aşamalı doğrulama kapatıldı.');

            return $this->redirectToRoute('panelix_profile');
        }

        $error = null;
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('profile-password', $request->request->getString('_csrf_token'))) {
                throw $this->createAccessDeniedException();
            }
            $current = $request->request->getString('current');
            $new = $request->request->getString('password');
            if (!password_verify($current, (string) $user->getPassword())) {
                $error = 'Mevcut şifrenizi kontrol edin.';
            } elseif ($new !== $request->request->getString('confirm') || $new === $current
                || !Credentials::valid($new)) {
                $error = 'En az 8 karakterli farklı bir şifre seçin ve iki alana aynı şifreyi yazın.';
            } else {
                $user->setPassword(Credentials::hash($new));
                $this->entityManager->flush();
                $request->getSession()->migrate(true);
                $this->addFlash('success', 'Şifre değiştirildi.');

                return $this->redirectToRoute('panelix_profile');
            }
        }

        return $this->render('web/Account/profile.html.twig', [
            'panelUser' => $user,
            'passwordError' => $error,
        ], new Response(status: $error ? 422 : 200, headers: ['Cache-Control' => 'private, no-store']));
    }
}
