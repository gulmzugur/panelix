<?php

declare(strict_types=1);

namespace App\Module\Account\Controller\Api;

use App\Module\Account\Entity\Account;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

final class AccountApiController extends AbstractController
{
    #[Route('/api/accounts', name: 'api_accounts', methods: ['GET'])]
    public function accounts(EntityManagerInterface $entityManager): JsonResponse
    {
        $accounts = $entityManager->createQueryBuilder()
            ->select('a.uuid', 'a.name')
            ->from(Account::class, 'a')
            ->orderBy('a.name', 'ASC')
            ->getQuery()
            ->getArrayResult();

        return $this->json(['accounts' => $accounts]);
    }
}
