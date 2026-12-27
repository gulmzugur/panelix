<?php

declare(strict_types=1);

namespace App\Module\Panel\Controller\Web;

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

    /**
     * Panel içinden güncelleme (POST): scripts/release/update.sh'ı arka planda
     * başlatır (sudoers whitelist; script git pull + rsync + install.sh update
     * yapar ve panelin kendisi de dahil yeniler). Yanıt hemen döner; ilerleme
     * /opt/panelix/logs/update.log dosyasından izlenir.
     */
    #[IsCsrfTokenValid('panelix_admin_app_update', tokenKey: '_csrf_token', methods: ['POST'])]
    public function runSelfUpdate(Request $request, CommandExecutor $executor): Response
    {
        if (!$request->isMethod('POST')) {
            return new JsonResponse(['status' => 'POST required']);
        }

        $command = new Command();
        $command->setName('PanelSelfUpdate');
        // Script kendi kendini nohup ile arka plana alıp hemen döner (sudo hızlı kesilir)
        $command->setCommand('/usr/bin/sudo /opt/panelix/scripts/release/update.sh');

        try {
            $executor->execute($command, 10);
            EventQueue::addEvent(EventQueue::EVENT_SERVICE_RESTART, null, ['type' => 'self-update']);
            $this->addFlash('info', 'Güncelleme arka planda başlatıldı. Sonuç güncelleme günlüğüne yazılacak.');
        } catch (\Exception $e) {
            $this->addFlash('danger', 'Panel güncellemesi başlatılamadı.');
        }

        return $this->redirectToRoute('panelix_dashboard');
    }
}