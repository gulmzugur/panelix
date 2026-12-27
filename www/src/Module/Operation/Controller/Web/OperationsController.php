<?php

declare(strict_types=1);

namespace App\Module\Operation\Controller\Web;

use App\Module\Operation\Entity\Attempt;
use App\Module\Operation\Service\Operations;
use App\Module\Operation\Service\Runner;
use App\Module\Operation\Status;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
#[IsCsrfTokenValid(new Expression('request.getBaseUrl() ~ request.getPathInfo()'), tokenKey: '_csrf_token', methods: ['POST'])]
final class OperationsController extends AbstractController
{
    public function __construct(private readonly Operations $operations)
    {
    }

    public function index(Request $request): Response
    {
        $status = Status::tryFrom($request->query->getString('status'));
        $counts = $this->operations->counts();
        $total = $status ? ($counts[$status->value] ?? 0) : array_sum($counts);
        $pages = max(1, (int) ceil($total / Operations::PAGE_SIZE));
        $page = min($pages, max(1, $request->query->getInt('page', 1)));

        return $this->render('web/Operations/index.html.twig', [
            'operations' => $this->operations->list($status, $page),
            'page' => $page,
            'pages' => $pages,
            'counts' => $counts,
            'filter' => $status,
        ]);
    }

    public function view(string $operation): Response
    {
        $task = $this->operations->find($operation);

        if ($task === null) {
            throw $this->createNotFoundException();
        }

        $references = $this->operations->references($task);
        $parameters = match ($task->type()) {
            'backup.plan' => ['plan' => $references['resource'] ?? null],
            'package.install' => array_intersect_key($task->payload(), ['package' => true, 'candidate' => true]),
            default => [],
        };

        return $this->render('web/Operations/view.html.twig', [
            'references' => $references,
            'parameters' => $parameters,
            'operation' => $task,
            'attempts' => $this->operations->attempts($task),
        ]);
    }

    public function status(string $operation): JsonResponse
    {
        $task = $this->operations->find($operation);

        if ($task === null) {
            return $this->json(['error' => ['code' => 'not_found']], 404);
        }

        $attempts = array_map(
            static fn (Attempt $attempt) => [
                'uuid' => $attempt->uuid(),
                'no' => $attempt->attemptNo(),
                'status' => $attempt->status()->value,
                'duration' => $attempt->durationMs(),
                'error' => $attempt->errorCode(),
            ],
            $this->operations->attempts($task),
        );

        $response = $this->json([
            'operation' => [
                'uuid' => $task->uuid(),
                'status' => $task->status()->value,
                'stage' => $task->stage(),
                'progress' => $task->progress(),
                'output' => $task->output(),
                'error' => ['code' => $task->errorCode()],
                'attempts' => $attempts,
            ],
        ]);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    public function cancel(string $operation, Runner $runner): Response
    {
        $task = $this->operations->find($operation) ?? throw $this->createNotFoundException();
        if ($runner->cancel($task, $this->getUser())) {
            $this->addFlash('success', 'İşlem iptal edildi. Devam eden adımın durması zaman alabilir.');
        } else {
            $this->addFlash('warning', 'Bu işlem iptal edilemez.');
        }

        return $this->redirectToRoute('panelix_operation', ['operation' => $task->uuid()]);
    }

    public function retry(string $operation, Runner $runner): Response
    {
        $task = $this->operations->find($operation) ?? throw $this->createNotFoundException();
        if ($runner->retry($task, $this->getUser())) {
            $this->addFlash('success', 'İş yeniden kuyruğa alındı.');
        } else {
            $this->addFlash('warning', 'Yalnızca başarısız işler yeniden denenebilir.');
        }

        return $this->redirectToRoute('panelix_operation', ['operation' => $task->uuid()]);
    }
}
