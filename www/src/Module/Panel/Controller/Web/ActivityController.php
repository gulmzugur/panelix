<?php

declare(strict_types=1);

namespace App\Module\Panel\Controller\Web;

use App\Module\Account\Service\Accounts;
use App\Module\Panel\Entity\Event;
use App\Module\Panel\Service\ModuleDirectory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Etkinlik akışı ve audit görünümü.
 *
 * İki görünüm aynı Event kaynağını okur; kopya ekran üretilmez:
 *  - /activity — insan-okur olay akışı (aktör/hedef/sonuç filtreli)
 *  - /audits   — değişiklik odaklı tablo (önceki/sonraki değer özeti)
 */
final class ActivityController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function activity(Request $request, ModuleDirectory $directory): Response
    {
        if ($request->query->get('target') === 'account' && !$request->query->has('actor')
            && $request->query->get('view') !== 'details') {
            return $this->render('web/Panel/directory.html.twig', [
                'heading' => 'Hesap Etkinliği',
                'description' => 'Devam etmek için bir hesap seçin.',
                'management' => 'Tüm hesap etkinlikleri',
                'target' => 'panelix_account_activity',
                'accounts' => $directory->accounts(),
            ]);
        }

        $criteria = [];

        $actor = $request->query->get('actor');

        if ($actor !== null && $actor !== '') {
            $criteria['actorType'] = $actor;
        }

        $target = $request->query->get('target');

        if ($target !== null && $target !== '') {
            $criteria['targetType'] = $target;
        }

        $events = $this->entityManager->getRepository(Event::class)->findBy(
            $criteria,
            ['id' => 'DESC'],
            200
        );

        $counts = $this->counts();

        return $this->render('web/Panel/activity.html.twig', [
            'events' => $events,
            'actor' => $actor,
            'target' => $target,
            'counts' => $counts,
        ]);
    }

    public function audits(Request $request, Accounts $accounts): Response
    {
        $criteria = [];

        $uuid = $request->query->getString('account');
        $account = null;
        if ('' !== $uuid) {
            $account = $accounts->find($uuid)
                ?? throw $this->createNotFoundException();
            $criteria['targetType'] = 'account';
            $criteria['targetId'] = $account->id();
        }

        $events = $this->entityManager->getRepository(Event::class)->findBy(
            $criteria,
            ['id' => 'DESC'],
            200
        );

        return $this->render('web/Panel/audits.html.twig', [
            'events' => $events,
            'account' => $account,
        ]);
    }

    /**
     * @return array<string, int>
     */
    private function counts(): array
    {
        $counts = [];
        $rows = $this->entityManager->getRepository(Event::class)->createQueryBuilder('e')
            ->select('e.actorType AS actor, COUNT(e.id) AS c')
            ->groupBy('e.actorType')
            ->getQuery()
            ->getArrayResult();

        foreach ($rows as $row) {
            $counts['actor:' . ($row['actor'] ?? '-')] = (int) $row['c'];
        }

        $rows = $this->entityManager->getRepository(Event::class)->createQueryBuilder('e')
            ->select('e.targetType AS target, COUNT(e.id) AS c')
            ->groupBy('e.targetType')
            ->getQuery()
            ->getArrayResult();

        foreach ($rows as $row) {
            $counts['target:' . ($row['target'] ?? '-')] = (int) $row['c'];
        }

        $counts['total'] = array_sum($counts);

        return $counts;
    }
}
