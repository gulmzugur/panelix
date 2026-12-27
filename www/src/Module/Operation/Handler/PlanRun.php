<?php

declare(strict_types=1);

namespace App\Module\Operation\Handler;

use App\Module\Backup\Entity\BackupPlanRun;
use App\Module\Backup\Service\Plans;
use App\Module\Backup\Service\Scheduler;
use App\Module\Operation\Entity\Operation;
use App\Module\Operation\Exception\Exception;

/**
 * backup.plan — yedek planını kuyruk üzerinden yürütür.
 */
final class PlanRun implements Handler
{
    public function __construct(
        private readonly Plans $plans,
        private readonly Scheduler $scheduler,
    ) {
    }

    public function type(): string
    {
        return 'backup.plan';
    }

    public function run(Operation $operation, Context $context): void
    {
        $uuid = $operation->payload()['plan'] ?? null;
        if (!is_string($uuid) || 'backup_plan' !== $operation->resourceType()) {
            throw Exception::missing('backup plan');
        }
        $plan = $this->plans->find($uuid);
        if (null === $plan || $plan->id() !== $operation->resourceId()) {
            throw Exception::missing('backup plan');
        }

        $target = $this->scheduler->target($plan);
        if ($target['account'] !== $operation->account() || $target['payload'] !== $operation->payload()) {
            throw Exception::failed('Yedek planının kapsamı değişti.');
        }

        $context
            ->stage('backup')
            ->output(sprintf('Plan "%s" yürütülüyor...', $plan->name()));

        $context->heartbeat();

        $run = $this->scheduler->run($plan, $context->heartbeat(...));

        $context->output($run->message() ?? '');

        if ($run->status() !== BackupPlanRun::STATUS_SUCCESS) {
            throw Exception::failed('Backup plan run finished with failures.');
        }
    }
}
