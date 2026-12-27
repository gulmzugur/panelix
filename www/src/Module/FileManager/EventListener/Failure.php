<?php

declare(strict_types=1);

namespace App\Module\FileManager\EventListener;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Contracts\Translation\TranslatorInterface;

#[AsEventListener(event: KernelEvents::EXCEPTION)]
final class Failure
{
    public function __construct(private readonly TranslatorInterface $translator)
    {
    }

    public function __invoke(ExceptionEvent $event): void
    {
        $route = (string) $event->getRequest()->attributes->get('_route');
        if (!str_starts_with($route, 'panelix_domain_file_') || in_array($route, [
            'panelix_domain_file_manager', 'panelix_domain_file_create', 'panelix_domain_file_download',
        ], true)) {
            return;
        }

        $error = $event->getThrowable();
        if ($error instanceof BadRequestHttpException) {
            $response = new JsonResponse(['error' => $this->translator->trans('Geçersiz dosya isteği.')], 400);
        } elseif ($error instanceof HttpExceptionInterface || $error instanceof AccessDeniedException || $error instanceof AuthenticationException) {
            return;
        } elseif ($error instanceof \InvalidArgumentException) {
            $response = new JsonResponse(['error' => $this->translator->trans('Dosya yolu veya işlem parametreleri geçersiz.')], 422);
        } elseif ($error instanceof \RuntimeException || $error instanceof \JsonException) {
            $response = new JsonResponse(['error' => $this->translator->trans('Dosya işlemi tamamlanamadı. Dosyayı ve izinleri kontrol edin.')], 500);
        } else {
            return;
        }

        $response->headers->set('Cache-Control', 'private, no-store');
        $event->setResponse($response);
    }
}
