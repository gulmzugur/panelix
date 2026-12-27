<?php

declare(strict_types=1);

namespace App\Module\Docker\Controller\Api;

use App\Module\Docker\Entity\DockerContainer;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Docker container liste API endpoint'i.
 * ApiTokenAuthenticator (X-API-KEY) ile korunur (security.yaml ^/api firewall).
 */
#[Route('/api')]
final class DockerApiController extends AbstractController
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    #[Route('/docker/containers', name: 'api_docker_containers', methods: ['GET'])]
    public function dockerContainers(): JsonResponse
    {
        $containers = $this->entityManager->createQueryBuilder()
            ->select('c.uuid AS uuid', 'c.name AS name', 'c.image AS image', 'c.status AS status', 'd.domainName AS domain', 'd.uuid AS domainUuid', 'a.uuid AS accountUuid')
            ->from(DockerContainer::class, 'c')
            ->leftJoin('c.domain', 'd')
            ->leftJoin('d.account', 'a')
            ->orderBy('c.name', 'ASC')
            ->getQuery()->getArrayResult();

        return $this->json(['containers' => $containers]);
    }
}
