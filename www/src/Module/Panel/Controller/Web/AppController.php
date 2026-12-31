<?php

declare(strict_types=1);

namespace App\Module\Panel\Controller\Web;

use App\Module\Panel\Service\ReleaseState;
use App\Module\Panel\Service\EventQueue;
use App\Module\Panel\Service\Settings;
use App\Shared\System\Command;
use App\Shared\System\CommandExecutor;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

final class AppController extends AbstractController
{
    public function __construct(private readonly Settings $settings)
    {
    }

    public function autologin(): Response
    {
        // AutoLoginAuthenticator devre dışıyken /autologin panel'e düşer.
        return $this->redirectToRoute('panelix_accounts');
    }

    /**
     * Duyuru okundu işareti (config tablosu).
     */
    #[IsCsrfTokenValid('announcement', tokenKey: '_csrf_token')]
    public function announcementRead(Request $request): Response
    {
        if (!$request->isMethod('POST')) {
            return new JsonResponse(['status' => 'POST required']);
        }

        $this->settings->save(['announcement_read' => date('Y-m-d H:i:s')]);

        return new JsonResponse(['status' => 'ok']);
    }

    /**
     * Panel sürüm kontrolü (config tablosundaki latest_app_version ile).
     */
    public function checkAppVersion(): Response
    {
        $latest = $this->settings->get('latest_app_version');
        $current = (string) $this->getParameter('app_version');

        return new JsonResponse([
            'currentVersion' => $current,
            'latestVersion' => $latest,
            'updateAvailable' => $current !== '' && $latest !== null && $latest !== '' && version_compare($latest, $current, '>'),
        ]);
    }

    public function updateLog(): Response
    {
        $this->denyAccessUnlessGranted('ROLE_SUPER_ADMIN');
        $tail = new \Symfony\Component\Process\Process([
            '/usr/bin/sudo', '-n', '/usr/bin/tail', '-c', '65536', '--', '/opt/panelix/update/update.log',
        ]);
        try {
            $tail->setTimeout(4);
            $tail->run();
            $log = $tail->isSuccessful() ? $tail->getOutput() : null;
        } catch (\Symfony\Component\Process\Exception\ExceptionInterface) {
            $log = null;
        }
        $view = [
            'releaseStatus' => ReleaseState::current(),
            'latestVersion' => $this->settings->get('latest_app_version'),
            'entries' => \App\Module\Panel\Service\UpdateLog::entries($log ?? ''),
            'unavailable' => $log === null,
        ];
        $response = $this->render('web/Panel/update.html.twig', $view);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    #[IsCsrfTokenValid('panelix_admin_app_update', tokenKey: '_csrf_token', methods: ['POST'])]
    public function runSelfUpdate(Request $request, CommandExecutor $executor): Response
    {
        if (!$request->isMethod('POST')) {
            return new JsonResponse(['status' => 'POST required']);
        }

        $this->denyAccessUnlessGranted('ROLE_SUPER_ADMIN');
        if (in_array(ReleaseState::current(), ReleaseState::ACTIVE, true)) {
            $this->addFlash('info', 'Güncelleme yapılıyor.');
            return $this->redirectToRoute('panelix_settings', ['_fragment' => 'updates']);
        }
        $version = $request->request->getString('release');
        $hash = $this->settings->get('release_sha256') ?? '';
        if (!$request->request->getBoolean('backupConfirmed')
            || !preg_match('/^\d+\.\d+\.\d+$/D', $version) || !preg_match('/^[a-f0-9]{64}$/D', $hash)
            || $version !== $this->settings->get('latest_app_version')
            || !hash_equals($hash, $request->request->getString('digest'))
            || !version_compare($version, (string) $this->getParameter('app_version'), '>')) {
            $this->addFlash('danger', 'İmzalı sürümü tekrar kontrol edip yedek onayını verin.');
            return $this->redirectToRoute('panelix_settings', ['_fragment' => 'updates']);
        }
        $command = new Command();
        $command->setName('PanelSelfUpdate');
        $command->setCommand('/usr/bin/sudo -n /opt/panelix/scripts/release/update.sh '.$version.' '.$hash);

        try {
            $executor->execute($command, 10);
            EventQueue::addEvent('PANEL_UPDATE_STARTED', $this->getUser(), ['version' => $version]);
            $this->addFlash('info', 'Güncelleme arka planda başlatıldı. Sonuç güncelleme günlüğüne yazılacak.');
        } catch (\Exception $e) {
            $this->addFlash('danger', 'Panel güncellemesi başlatılamadı.');
        }

        return $this->redirectToRoute('panelix_settings', ['_fragment' => 'updates']);
    }
}