<?php

declare(strict_types=1);

namespace App\Module\Operation\Handler;

use App\Module\Operation\Entity\Operation;

/**
 * Operasyon işleyicisi — her uzun iş türü (backup.plan, deploy, restore…) bir Handler.
 * run() içinde Exception fırlatmak işi FAILED yapar; Cancelled ise CANCELLED.
 */
interface Handler
{
    /**
     * Kuyrukta bu handler'a giden iş türü (örn. 'backup.plan').
     */
    public function type(): string;

    public function run(Operation $operation, Context $context): void;
}
