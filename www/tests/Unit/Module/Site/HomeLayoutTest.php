<?php

declare(strict_types=1);

namespace App\Tests\Unit\Module\Site;

use App\Module\Account\Entity\Account;
use App\Module\Site\Entity\Domain;
use PHPUnit\Framework\TestCase;

final class HomeLayoutTest extends TestCase
{
    public function testTurkishDirectoryAndDomain(): void
    {
        $account = new Account();
        $account->setName('DİSKET BİLİŞİM');
        self::assertSame('disket-bilisim', $account->directory());
        $account->setName('Gülmez');
        $domain = new Domain();
        $domain->setAccount($account);
        $domain->setDomainName('anindasorgu.com');
        $domain->setUser('panelix-test-home');
        self::assertSame('/home/gulmez/anindasorgu.com', $domain->userHome());
        $account->setName('disketbilişim');
        self::assertSame('disketbilisim', $account->directory());
    }
}
