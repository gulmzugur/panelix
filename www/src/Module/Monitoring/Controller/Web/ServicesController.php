<?php

declare(strict_types=1);

namespace App\Module\Monitoring\Controller\Web;

use App\Module\Monitoring\Service\SystemInfo;
use App\Module\Panel\Service\EventQueue;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Servis yönetimi: systemctl durumları + restart/reload.
 * Servis adı whitelist'i SystemInfo::services listesiyle sınırlıdır.
 */
class ServicesController extends AbstractController
{
    public function __construct(
        private readonly SystemInfo $systemInfo,
    ) {
    }

    public function index(): Response
    {
        return $this->render('web/Monitoring/services.html.twig', [
            'services' => $this->systemInfo->servicesStatus(),
            'panelPhp' => PHP_VERSION,
        ]);
    }

    public function switchState(Request $request, string $service, string $operation): Response
    {
        if (!in_array($operation, ['start', 'stop'], true)) {
            throw $this->createNotFoundException();
        }

        return $this->act($request, $service, $operation);
    }

    public function restart(Request $request, string $service): Response
    {
        return $this->act($request, $service, 'restart');
    }

    public function reload(Request $request, string $service): Response
    {
        return $this->act($request, $service, 'reload');
    }

    private function act(Request $request, string $service, string $action): Response
    {
        if (!$request->isMethod('POST')) {
            return $this->redirectToRoute('panelix_services');
        }

        $token = $request->request->getString('_csrf_token');
        if (!$this->isCsrfTokenValid('service:'.$service.':'.$action, $token)) {
            throw $this->createAccessDeniedException();
        }

        try {
            [$event, $message] = match ($action) {
                'start' => [EventQueue::EVENT_SERVICE_START, 'başlatıldı'],
                'stop' => [EventQueue::EVENT_SERVICE_STOP, 'durduruldu'],
                'reload' => [EventQueue::EVENT_SERVICE_RELOAD, 'yapılandırması yeniden yüklendi'],
                'restart' => [EventQueue::EVENT_SERVICE_RESTART, 'yeniden başlatıldı'],
            };
            match ($action) {
                'start', 'stop' => $this->systemInfo->switchService($service, $action === 'start'),
                'reload' => $this->systemInfo->reloadService($service),
                'restart' => $this->systemInfo->restartService($service),
            };
            EventQueue::addEvent($event, $this->getUser(), ['service' => $service]);
            $this->addFlash('success', sprintf('%s %s', $service, $message));
        } catch (\Exception) {
            if (isset($event)) {
                EventQueue::addEvent($event, $this->getUser(), ['service' => $service], meta: ['result' => 'failed']);
            }
            $this->addFlash('danger', 'Servis işlemi tamamlanamadı.');
        }

        return $this->redirectToRoute('panelix_services');
    }
}
