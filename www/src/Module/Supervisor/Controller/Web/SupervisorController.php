<?php

declare(strict_types=1);

namespace App\Module\Supervisor\Controller\Web;

use App\Module\Panel\Service\EventQueue;
use App\Module\Site\Entity\Domain;
use App\Module\Supervisor\Entity\SupervisorProcess;
use App\Module\Supervisor\Service\Programs;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

final class SupervisorController extends AbstractController
{
    public function __construct(private readonly Programs $programs)
    {
    }

    public function index(Domain $site): Response
    {
        $states = $failures = [];
        foreach ($site->supervisorProcesses() as $process) {
            $states[$process->uuid()] = $this->programs->status($site, $process->name())['state'] ?? 'unknown';
            if (in_array($states[$process->uuid()], ['fatal', 'backoff', 'exited'], true)
                && str_contains($this->programs->log($site, $process->name(), 10, true), 'Could not open input file:')) {
                $failures[$process->uuid()] = 'PHP komuttaki dosyayı açamadı. Dosya yolunu ve site kullanıcısının okuma iznini kontrol edin.';
            }
        }

        return $this->render('web/Domain/processes.html.twig', ['domain' => $site, 'states' => $states, 'failures' => $failures]);
    }

    #[IsCsrfTokenValid(new Expression('request.getBaseUrl() ~ request.getPathInfo()'), tokenKey: '_csrf_token', methods: ['POST'])]
    public function new(Request $request, Domain $site): Response
    {
        if (!$request->isMethod('POST')) {
            return $this->listing($site);
        }

        try {
            $worker = $this->programs->create($site, $request->request->getString('name'));
        } catch (\InvalidArgumentException $error) {
            $this->addFlash('danger', $error->getMessage());

            return $this->listing($site);
        }

        return $this->save($request, $site, $worker);
    }

    #[IsCsrfTokenValid(new Expression('request.getBaseUrl() ~ request.getPathInfo()'), tokenKey: '_csrf_token', methods: ['POST'])]
    public function edit(Request $request, Domain $site, string $process): Response
    {
        if (!$request->isMethod('POST')) {
            return new JsonResponse($this->serialize($this->process($site, $process)));
        }

        return $this->save($request, $site, $this->process($site, $process));
    }

    private function save(Request $request, Domain $site, SupervisorProcess $worker): Response
    {
        $input = $request->request;
        $new = null === $worker->id();
        $worker->setCommand(trim($input->getString('command', $worker->command() ?? '')));
        $directory = $input->getString('workingDirectory', $worker->workdir() ?? '');
        $worker->setWorkingDirectory('' === $directory ? $site->userHome() : $directory);
        $worker->setNumProcs($input->getInt('numProcs', $worker->numProcs()));
        $worker->setAutoStart($input->getBoolean('autoStart', $worker->autoStart()));
        $worker->setAutoRestart($input->getBoolean('autoRestart', $worker->autoRestart()));
        $worker->setStopTimeout($input->getInt('stopTimeout', $worker->stopTimeout()));

        $response = $this->listing($site);
        try {
            $this->programs->save($worker);
        } catch (\Exception $error) {
            $this->addFlash('danger', $error instanceof \InvalidArgumentException
                ? 'Süreç ayarları geçersiz.' : 'Supervisor yapılandırması kaydedilemedi.');

            return $response;
        }

        $event = $new ? EventQueue::EVENT_SUPERVISOR_ADD : EventQueue::EVENT_SUPERVISOR_UPDATE;
        EventQueue::addEvent($event, $this->getUser(), [
            'uuid' => $worker->uuid(),
            'domainName' => $site->getDomainName(),
            'name' => $worker->name(),
        ]);
        $this->addFlash('success', $new ? 'Süreç oluşturuldu.' : 'Süreç güncellendi.');

        return $response;
    }

    private function listing(Domain $site): Response
    {
        return $this->redirectToRoute('panelix_domain_supervisor', [
            'account' => $site->account()->uuid(),
            'domain' => $site->getDomainName(),
        ]);
    }

    #[IsCsrfTokenValid(new Expression('request.getBaseUrl() ~ request.getPathInfo()'), tokenKey: '_csrf_token', methods: ['POST'])]
    public function delete(Domain $site, string $process): Response
    {
        $worker = $this->process($site, $process);
        $response = $this->listing($site);
        try {
            $this->programs->delete($worker);
        } catch (\Exception) {
            $this->addFlash('danger', 'Süreç kaldırılamadı.');

            return $response;
        }

        EventQueue::addEvent(EventQueue::EVENT_SUPERVISOR_DELETE, $this->getUser(), [
            'uuid' => $worker->uuid(),
            'domainName' => $site->getDomainName(),
            'name' => $worker->name(),
        ]);
        $this->addFlash('success', 'Süreç silindi.');

        return $response;
    }

    public function restart(Request $request, Domain $site, string $process): Response
    {
        $action = $request->request->getString('action', 'restart');
        $token = $request->getBaseUrl().$request->getPathInfo().'/'.$action;
        if (!$this->isCsrfTokenValid($token, $request->request->getString('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }

        $worker = $this->process($site, $process);

        try {
            if (!in_array($action, ['start', 'stop', 'restart'], true)) {
                throw new \InvalidArgumentException('Geçersiz işlem.');
            }
            $this->programs->control($site, $worker->name(), $action);
        } catch (\Exception) {
            $this->addFlash('danger', 'Süreç işlemi uygulanamadı.');

            return $this->listing($site);
        }

        EventQueue::addEvent(EventQueue::EVENT_SUPERVISOR_RESTART, $this->getUser(), [
            'uuid' => $worker->uuid(),
            'domainName' => $site->getDomainName(),
            'action' => $action,
        ]);
        $this->addFlash('success', ['start' => 'Süreç başlatıldı.', 'stop' => 'Süreç durduruldu.', 'restart' => 'Süreç yeniden başlatıldı.'][$action]);

        return $this->listing($site);
    }

    private function process(Domain $domain, string $uuid): SupervisorProcess
    {
        return $this->programs->find($domain, $uuid) ?? throw $this->createNotFoundException();
    }

    private function serialize(SupervisorProcess $process): array
    {
        return [
            'uuid' => $process->uuid(),
            'name' => $process->name(),
            'command' => $process->command(),
            'workingDirectory' => $process->workdir(),
            'userName' => $process->user(),
            'numProcs' => $process->numProcs(),
            'autoStart' => $process->autoStart(),
            'autoRestart' => $process->autoRestart(),
            'stopTimeout' => $process->stopTimeout(),
        ];
    }
}
