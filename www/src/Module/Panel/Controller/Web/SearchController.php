<?php

declare(strict_types=1);

namespace App\Module\Panel\Controller\Web;

use App\Module\Account\Entity\AccountUser;
use App\Module\Panel\Service\ModuleDirectory;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

final class SearchController extends AbstractController
{
    public function index(Request $request, ModuleDirectory $directory): JsonResponse
    {
        $term = trim($request->query->getString('q'));
        if ($term === '' || mb_strlen($term) > 100) {
            return $this->json([]);
        }

        $user = $this->getUser();
        $owner = null;
        if ($user instanceof AccountUser) {
            $owner = $user->account();
            if ($owner === null) {
                return $this->json([]);
            }
        } elseif (!$this->isGranted('ROLE_ADMIN')) {
            return $this->json([]);
        }

        $results = [];
        foreach ($directory->search($term, $owner) as $row) {
            $account = ['account' => $row['account']];
            $results[] = [
                'label' => $row['domain'] ?? $row['name'],
                'url' => isset($row['domain'])
                    ? $this->generateUrl('panelix_domain', $account + ['domain' => $row['domain']])
                    : $this->generateUrl('panelix_account', $account),
            ];
        }

        return $this->json($results);
    }
}
