<?php

declare(strict_types=1);

namespace App\Module\Backup\Service;

use App\Module\Backup\Entity\BackupPlan;
use App\Module\Backup\Entity\BackupTarget;
use App\Shared\Database\Uuid;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;

final class Plans
{
    public function __construct(private readonly EntityManagerInterface $entities)
    {
    }

    /** @return list<BackupPlan> */
    public function all(): array
    {
        return $this->query()->orderBy('plan.name', 'ASC')->getQuery()->getResult();
    }

    public function find(string $uuid): ?BackupPlan
    {
        $uuid = Uuid::parse($uuid);

        return $uuid === null ? null : $this->lookup($uuid);
    }

    public function get(string $uuid): BackupPlan
    {
        $uuid = Uuid::parse($uuid) ?? throw new \InvalidArgumentException('Geçersiz plan UUID’si.');

        return $this->lookup($uuid) ?? throw new \RuntimeException('Backup plan not found');
    }

    public function delete(BackupPlan $plan): void
    {
        $this->entities->remove($plan);
        $this->entities->flush();
    }

    public function register(BackupTarget $target): BackupTarget
    {
        $existing = $this->match($target);
        if ($existing !== null) {
            return $existing;
        }
        $this->entities->persist($target);

        return $target;
    }

    public function saveTarget(?BackupTarget $previous, BackupTarget $target): void
    {
        $existing = $this->match($target);
        if ($existing !== null && $existing !== $previous) {
            throw new \InvalidArgumentException('Bu hedef zaten kayıtlı.');
        }

        if ($previous === null) {
            $this->entities->persist($target);
        } else {
            $previous->update($target);
        }
        $this->entities->flush();
    }

    private function match(BackupTarget $target): ?BackupTarget
    {
        return $this->entities->getRepository(BackupTarget::class)->findOneBy(['fingerprint' => $target->fingerprint()]);
    }

    private function lookup(string $uuid): ?BackupPlan
    {
        return $this->query()
            ->where('plan.uuid = :uuid')
            ->setParameter('uuid', $uuid)
            ->getQuery()->getOneOrNullResult();
    }

    private function query(): QueryBuilder
    {
        return $this->entities->createQueryBuilder()
            ->select('plan', 'owner', 'site', 'currentOwner', 'target')
            ->from(BackupPlan::class, 'plan')
            ->leftJoin('plan.account', 'owner')
            ->leftJoin('plan.target', 'target')
            ->leftJoin('plan.site', 'site')
            ->leftJoin('site.account', 'currentOwner');
    }
}
