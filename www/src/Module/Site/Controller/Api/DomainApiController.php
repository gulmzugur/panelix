<?php

declare(strict_types=1);

namespace App\Module\Site\Controller\Api;

use App\Module\Site\Entity\Domain;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api')]
final class DomainApiController extends AbstractController
{
    #[Route('/domains', name: 'api_domains', methods: ['GET'])]
    public function domains(EntityManagerInterface $em): JsonResponse
    {
        $domains = $em->createQueryBuilder()
            ->select('d.uuid, a.uuid AS accountUuid, d.domainName, d.type, a.name AS account')
            ->from(Domain::class, 'd')
            ->join('d.account', 'a')
            ->orderBy('d.domainName')
            ->getQuery()
            ->getArrayResult();

        return $this->json($domains);
    }
}
