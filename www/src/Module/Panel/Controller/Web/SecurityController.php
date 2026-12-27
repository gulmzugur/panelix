<?php

declare(strict_types=1);

namespace App\Module\Panel\Controller\Web;

use App\Module\Panel\Entity\AccessCode;
use App\Module\Panel\Entity\User;
use App\Module\Panel\Service\EventQueue;
use App\Shared\Security\Mfa;
use Doctrine\ORM\EntityManagerInterface;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Writer\SvgWriter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

final class SecurityController extends AbstractController
{
    public function __construct(
        private readonly AuthenticationUtils $authenticationUtils,
        private readonly EntityManagerInterface $entityManager,
        private readonly Mfa $mfa,
    ) {
    }

    public function login(): Response
    {
        if ($this->getUser()) {
            return $this->redirectToRoute('panelix_dashboard');
        }

        $error = $this->authenticationUtils->getLastAuthenticationError();
        $lastUsername = $this->authenticationUtils->getLastUsername();

        return $this->render('web/Security/login.html.twig', [
            'lastUsername' => $lastUsername,
            'error' => $error,
        ]);
    }

    public function logout(): void
    {
        // Logout firewallda ele alınır (security.yaml logout path).
        throw new \LogicException('This should never be reached.');
    }

    /**
     * İki mod:
     *  - challenge: mfaSecret + mfaEnabled hazır (login sonrası zorunlu doğrulama) — QR gösterilmez.
     *  - setup: ilk kurulum — QR + anahtar gösterilir, doğrulamadan sonra secret DB'ye yazılır.
     * İki modda da başarılı doğrulama mfaAuthenticated oturum bayrağını true yapar;
     * aksi halde RequestListener kullanıcıyı sonsuz döngüde /mfa/setup'a yönlendirir.
     */
    public function mfaSetup(Request $request): Response
    {
        /** @var User $user */
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }
        $session = $request->getSession();
        $setupKey = 'mfa_setup_'.$user->id();
        $mfa = $this->mfa;

        $challenge = (bool) $user->mfaSecret() && $user->mfaEnabled();
        $error = false;

        if ($request->isMethod('POST')) {
            $csrfToken = $request->request->getString('_csrf_token');

            if (!$this->isCsrfTokenValid('mfa_setup', $csrfToken)) {
                $error = true;
            } else {
                $secret = $challenge ? $user->mfaSecret() : $session->get($setupKey);
                $digits = $request->request->all('digits');
                $code = count($digits) === 6 && count(array_filter($digits, 'is_string')) === 6
                    ? implode('', $digits)
                    : '';
                $backup = trim($request->request->getString('recovery'));
                $used = $challenge && $backup !== '' && $this->entityManager->getConnection()->executeStatement(
                    'DELETE FROM access_code WHERE purpose = ? AND subject = ? AND digest = ? AND expires > ?',
                    ['mfa', AccessCode::subject($user), hash('sha256', $backup), time()]
                ) === 1;

                if ($used || ($secret && preg_match('/^[0-9]{6}$/D', $code) && $mfa->verify($secret, $code))) {
                    if (!$challenge) {
                        $user->setMfaEnabled(true);
                        $user->setMfaSecret($secret);
                        $user->setUsesSoftwareToken(true);
                        $session->remove($setupKey);
                        $codes = [];
                        $this->entityManager->getConnection()->delete('access_code', ['purpose' => 'mfa', 'subject' => AccessCode::subject($user)]);
                        for ($i = 0; $i < 8; ++$i) {
                            $codes[] = $value = bin2hex(random_bytes(10));
                            $this->entityManager->persist(new AccessCode($user, $value, 'mfa', 2147483647));
                        }
                        $this->entityManager->flush();

                        EventQueue::addEvent(EventQueue::EVENT_MFA_ENABLE, $user, []);
                        $this->addFlash('success', '2FA etkinleştirildi');
                    }

                    $request->getSession()->set('mfaAuthenticated', true);

                    if ($challenge) {
                        return $this->redirectToRoute('panelix_dashboard');
                    }

                    return $this->render('web/Security/codes.html.twig', ['codes' => $codes],
                        new Response(headers: ['Cache-Control' => 'private, no-store']));
                }

                $error = true;
            }
        }

        if ($challenge) {
            $secret = null;
            $qrUri = null;
        } else {
            $secret = $session->get($setupKey) ?: $mfa->generate();
            $session->set($setupKey, $secret);
            $qrUri = Builder::create()
                ->writer(new SvgWriter())
                ->data($mfa->provisioningUri($secret, (string) $user->email()))
                ->size(180)
                ->margin(0)
                ->build()
                ->getDataUri();
        }

        return $this->render('web/Security/mfa-setup.html.twig', [
            'mode' => $challenge ? 'challenge' : 'setup',
            'secret' => $secret,
            'qrUri' => $qrUri,
            'maskedEmail' => $this->maskEmail((string) $user->email()),
            'error' => $error,
        ], new Response(headers: ['Cache-Control' => 'private, no-store']));
    }

    /**
     * auth ekranındaki maskeleme ile aynı biçim: ad••@domain
     */
    private function maskEmail(string $email): string
    {
        return preg_replace('/^(.{2}).*(@.*)$/', '$1•••$2', $email) ?: $email;
    }
}
