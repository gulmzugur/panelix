<?php

declare(strict_types=1);

namespace App\Tests\Unit\Module\Fail2ban;

use App\Module\Fail2ban\Command\BanCommand;
use App\Module\Fail2ban\Command\StatusCommand;
use App\Module\Fail2ban\Command\UnbanCommand;
use App\Module\Fail2ban\Service\Fail2ban;
use App\Module\Panel\Service\EventQueue;
use App\Shared\System\Command;
use App\Shared\System\CommandExecutor;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class Fail2banTest extends TestCase
{
    protected function tearDown(): void
    {
        EventQueue::clear();
    }

    public function testEmptyAndUnavailableAreDistinct(): void
    {
        $client = $this->client("Status\nJail list:\t", 'invalid', null);
        self::assertTrue($client->overview()['available']);
        self::assertFalse($client->overview()['available']);
        self::assertFalse($client->overview()['available']);
    }

    public function testBansAreCountedPerJailAndAddressesAreUnique(): void
    {
        $status = "Currently failed: 3\r\nTotal failed: 4\r\nCurrently banned: 1\r\nTotal banned: 7\r\nBanned IP list: ";
        $client = $this->client('Jail list: sshd, nginx-http', $status.'2001:db8::1', $status.'2001:db8:0::1');
        $summary = $client->overview();
        self::assertTrue($summary['available']);
        self::assertSame(['nginx-http', 'sshd'], array_column($summary['jails'], 'jail'));
        self::assertSame(2, $summary['totalCurrentlyBanned']);
        self::assertSame(['2001:db8::1'], $summary['totalBannedIps']);
    }

    public function testInvalidInputNeverRunsACommand(): void
    {
        $client = $this->client();
        $console = new CommandTester(new BanCommand($client));
        foreach ([[], ['--jail' => 'sshd', '--ip' => '192.0.2.0/24'], ['--jail' => "sshd\n", '--ip' => '::1']] as $options) {
            self::assertSame(2, $console->execute($options));
        }
        self::assertNull($client->status('-invalid'));
    }

    public function testChangesAndFailuresAreAudited(): void
    {
        $client = $this->client('1', '0', null, 'unexpected');
        $options = ['--jail' => 'sshd', '--ip' => '192.0.2.1'];
        $ban = new CommandTester(new BanCommand($client));
        $unban = new CommandTester(new UnbanCommand($client));
        self::assertSame(0, $ban->execute($options));
        self::assertSame(0, $ban->execute($options));
        self::assertStringContainsString('Değişiklik yok.', $ban->getDisplay());
        self::assertSame(1, $unban->execute($options));
        self::assertStringNotContainsString('private', $unban->getDisplay());
        self::assertSame(1, $unban->execute($options));
        $events = EventQueue::queuedEvents();
        self::assertSame(['succeeded', 'unchanged', 'failed', 'failed'], array_column($events, 'result'));
        self::assertSame('system', $events[0]['actor']['type']);
        self::assertSame(EventQueue::EVENT_FAIL2BAN_UNBAN, $events[2]['event']);
    }

    public function testIncompleteStatusIsNotShownAsZero(): void
    {
        $console = new CommandTester(new StatusCommand($this->client('Currently banned: 5')));
        self::assertSame(1, $console->execute(['--jail' => 'sshd']));
    }

    private function client(?string ...$responses): Fail2ban
    {
        $executor = $this->createMock(CommandExecutor::class);
        $executor->expects(self::exactly(count($responses)))->method('execute')->willReturnCallback(
            static function (Command $command) use (&$responses): void {
                $response = array_shift($responses);
                if ($response === null) {
                    throw new \RuntimeException('private');
                }
                $command->setOutput($response);
            }
        );

        return new Fail2ban($executor);
    }
}
