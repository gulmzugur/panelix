<?php

declare(strict_types=1);

namespace App\Tests\Unit\Module\Account;

use App\Module\Account\Entity\Account;
use App\Module\Account\Entity\AccountUser;
use App\Module\Site\Entity\Domain;
use PHPUnit\Framework\TestCase;

final class AccountTest extends TestCase
{
    public function testRemovingAnOldMembershipPreservesTheNewOwnerOfTheSite(): void
    {
        $old = new Account();
        $new = new Account();
        $site = new Domain();
        $old->addDomain($site);
        $new->addDomain($site);
        $old->remove($site);

        self::assertCount(0, $old->domains());
        self::assertSame($new, $site->account());
        $new->remove($site);
        self::assertNull($site->account());
    }

    public function testOnlyAnOwnerIsReturnedAndRepeatedMembershipIsIgnored(): void
    {
        $account = new Account();
        $admin = new AccountUser();
        $admin->setRole(AccountUser::ROLE_ADMIN);
        $account->addAccountUser($admin);
        self::assertNull($account->owner());

        $owner = new AccountUser();
        $owner->setRole(AccountUser::ROLE_OWNER);
        $account->addAccountUser($owner);
        $account->addAccountUser($owner);
        self::assertCount(2, $account->accountUsers());
        self::assertSame($owner, $account->owner());

        $account->removeAccountUser($owner);
        self::assertNull($owner->account());
        self::assertNull($account->owner());
    }
}
