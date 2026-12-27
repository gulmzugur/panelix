<?php

declare(strict_types=1);

namespace App\Tests\Unit\Module\Backup;

use App\Module\Account\Entity\Account;
use App\Module\Backup\Entity\BackupPlan;
use App\Module\Site\Entity\Domain;
use PHPUnit\Framework\TestCase;

final class BackupPlanTest extends TestCase
{
    public function testSiteTransferRequiresExplicitReselection(): void
    {
        $site = new Domain();
        $site->setAccount(new Account());
        $plan = new BackupPlan();
        $plan->select($site);
        self::assertTrue($plan->covers($site));

        $site->setAccount(new Account());
        self::assertFalse($plan->covers($site));

        $plan->select($site);
        self::assertTrue($plan->covers($site));
    }

    public function testChangingScopeClearsPreviousRestrictions(): void
    {
        $account = new Account();
        $first = new Domain();
        $second = new Domain();
        $other = new Domain();
        $account->addDomain($first);
        $account->addDomain($second);
        $other->setAccount(new Account());

        $plan = new BackupPlan();
        $plan->select($first);
        self::assertFalse($plan->covers($second));
        $plan->select($account);
        self::assertTrue($plan->covers($second));
        self::assertFalse($plan->covers($other));
        $plan->select(null);
        self::assertTrue($plan->covers($other));
        self::assertNull($plan->account());
        self::assertNull($plan->site());
    }

    public function testUnassignedSiteCannotBeSelected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new BackupPlan())->select(new Domain());
    }
}
