<?php

declare(strict_types=1);

namespace App\Module\Panel\Controller\Web;

use App\Module\Panel\Service\Tokens;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

final class ApiTokenController extends AbstractController
{
    public function __construct(private readonly Tokens $tokenManager)
    {
    }

    public function index(Request $request): Response
    {
        $tokens = $this->tokenManager->forUser($this->getUser());

        if ($request->getPreferredFormat('json') === 'html') {
            return $this->render('web/Panel/tokens.html.twig', ['tokens' => $tokens]);
        }

        return new JsonResponse(['tokens' => $tokens]);
    }

    public function create(Request $request): Response
    {
        if (!$this->isCsrfTokenValid('token:create', $request->request->getString('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }

        try {
            $plainToken = $this->tokenManager->create(
                $this->getUser(),
                $request->request->getString('description', 'API token'),
                $request->request->getString('expiresDays', '0'),
            );
        } catch (\InvalidArgumentException $exception) {
            throw new BadRequestHttpException($exception->getMessage(), $exception);
        }

        $response = $request->getPreferredFormat('json') === 'html'
            ? $this->redirectToRoute('panelix_api_tokens')
            : $this->json(['token' => $plainToken]);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    public function copy(Request $request, string $token): JsonResponse
    {
        if (!$this->isCsrfTokenValid('token:copy:'.$token, $request->request->getString('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }

        $plain = $this->tokenManager->copy($token, $this->getUser());
        if ($plain === null) {
            throw $this->createNotFoundException();
        }

        return new JsonResponse(['token' => $plain], headers: ['Cache-Control' => 'private, no-store']);
    }

    public function revoke(Request $request, string $token): Response
    {
        if (!$this->isCsrfTokenValid('token:revoke:'.$token, $request->request->getString('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }
        $entry = $this->tokenManager->find($token, $this->getUser());

        if ($entry === null) {
            throw $this->createNotFoundException();
        }

        $this->tokenManager->revoke($entry);
        $this->addFlash('success', 'API anahtarı iptal edildi');

        return $this->redirectToRoute('panelix_api_tokens');
    }
}
