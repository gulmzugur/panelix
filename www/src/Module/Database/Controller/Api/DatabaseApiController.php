<?php

declare(strict_types=1);

namespace App\Module\Database\Controller\Api;

use App\Module\Database\Entity\Database;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Database liste API endpoint'i.
 * ApiTokenAuthenticator (X-API-KEY) ile korunur (security.yaml ^/api firewall).
 */
#[Route('/api')]
class DatabaseApiController extends AbstractController
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    #[Route('/databases', name: 'api_databases', methods: ['GET'])]
    public function databases(): JsonResponse
    {
        $databases = $this->entityManager->createQueryBuilder()
            ->select('db.uuid AS uuid', 'a.uuid AS accountUuid', 'db.name AS name', 'db.type AS type', 'd.domainName AS domain', 'd.uuid AS domainUuid', 's.engine AS server')
            ->from(Database::class, 'db')
            ->join('db.domain', 'd')
            ->join('d.account', 'a')
            ->leftJoin('db.databaseServer', 's')
            ->orderBy('db.name', 'ASC')
            ->getQuery()->getArrayResult();

        return $this->json(['databases' => $databases]);
    }
}
