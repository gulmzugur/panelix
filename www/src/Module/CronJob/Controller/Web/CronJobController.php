<?php

declare(strict_types=1);

namespace App\Module\CronJob\Controller\Web;

use App\Module\CronJob\Entity\CronJob;
use App\Module\CronJob\Service\Crontab;
use App\Module\Panel\Service\EventQueue;
use App\Module\Site\Entity\Domain;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

#[IsCsrfTokenValid(new Expression('request.getBaseUrl() ~ request.getPathInfo()'), tokenKey: '_csrf_token', methods: ['POST'])]
final class CronJobController extends AbstractController
{
    public function __construct(private readonly Crontab $crontab)
    {
    }

    public function index(Domain $site): Response
    {
        return $this->render('web/Domain/cron.html.twig', ['domain' => $site]);
    }

    public function new(Request $request, Domain $site): Response
    {
        $job = new CronJob();
        $job->setDomain($site);

        return $this->save($request, $site, $job);
    }

    public function edit(Request $request, Domain $site, string $job): Response
    {
        if (!$request->isMethod('POST')) {
            return new JsonResponse($this->serialize($this->job($site, $job)));
        }

        return $this->save($request, $site, $this->job($site, $job));
    }

    public function delete(Domain $site, string $job): Response
    {
        $task = $this->job($site, $job);

        return $this->publish($site, $task, EventQueue::EVENT_CRON_JOB_DELETE, 'Görev silindi.');
    }

    private function save(Request $request, Domain $site, CronJob $job): Response
    {
        $input = $request->request;
        $schedule = $job->schedule();
        foreach ($schedule as $field => $value) {
            $schedule[$field] = $input->getString($field, $value ?? '');
        }
        $command = $input->getString('command', $job->command() ?? '');
        $email = trim($input->getString('notificationEmail', $job->notificationEmail() ?? ''));
        $job->setSchedule(...$schedule);
        $job->setCommand(trim($command, " \t"));
        $job->setIsActive($input->getBoolean('isActive', $job->active()));
        $job->setNotificationEmail('' === $email ? null : $email);

        if (null === $job->id()) {
            return $this->publish($site, $job, EventQueue::EVENT_CRON_JOB_ADD, 'Görev oluşturuldu.');
        }

        return $this->publish($site, $job, EventQueue::EVENT_CRON_JOB_UPDATE, 'Görev güncellendi.');
    }

    private function publish(Domain $site, CronJob $job, string $event, string $message): Response
    {
        $response = $this->listing($site);
        try {
            if (EventQueue::EVENT_CRON_JOB_DELETE === $event) {
                $this->crontab->delete($job);
            } else {
                $this->crontab->save($job);
            }
        } catch (\InvalidArgumentException) {
            $this->addFlash('danger', 'Zamanlama, komut veya e-posta adresi geçersiz.');

            return $response;
        } catch (\Exception) {
            $this->addFlash('danger', 'Görevler sistemde güncellenemedi.');

            return $response;
        }

        EventQueue::addEvent($event, $this->getUser(), [
            'uuid' => $job->uuid(),
            'domainName' => $site->getDomainName(),
        ]);
        $this->addFlash('success', $message);

        return $response;
    }

    private function listing(Domain $site): Response
    {
        return $this->redirectToRoute('panelix_domain_cron_jobs', [
            'account' => $site->account()->uuid(),
            'domain' => $site->getDomainName(),
        ]);
    }

    private function job(Domain $domain, string $uuid): CronJob
    {
        return $this->crontab->find($domain, $uuid) ?? throw $this->createNotFoundException();
    }

    private function serialize(CronJob $cronJob): array
    {
        return [
            'uuid' => $cronJob->uuid(),
            ...$cronJob->schedule(),
            'command' => $cronJob->command(),
            'isActive' => $cronJob->active(),
            'notificationEmail' => $cronJob->notificationEmail(),
        ];
    }
}