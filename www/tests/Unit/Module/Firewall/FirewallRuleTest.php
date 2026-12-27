<?php

declare(strict_types=1);

namespace App\Tests\Unit\Module\Firewall;

use App\Module\Firewall\Entity\FirewallRule;
use App\Module\Firewall\Service\Firewall;
use App\Shared\System\Command;
use App\Shared\System\CommandExecutor;
use PHPUnit\Framework\TestCase;

final class FirewallRuleTest extends TestCase
{
    public function testPresetUsesItsOwnPortsAndKeepsTheSameUuidWhenToggled(): void
    {
        $rule = new FirewallRule('20-21', '999', 'tcp', '192.0.2.0/24');
        $uuid = $rule->uuid();
        self::assertSame('20-21', $rule->port());
        self::assertFalse($rule->active());
        $rule->toggle();
        self::assertTrue($rule->active());
        self::assertSame($uuid, $rule->uuid());
    }

    public function testCustomPortsAndIpv6(): void
    {
        $rule = new FirewallRule('custom', '53,65534-65535', 'udp', '2001:db8::/32');
        self::assertSame('53,65534-65535', $rule->port());
        self::assertSame('2001:db8::/32', $rule->sourceIp());
    }

    public function testEquivalentSourcesAndPortListsUseOneRepresentation(): void
    {
        $rule = new FirewallRule('custom', '443,80-83,80,81-84,443', 'tcp', '192.0.2.99/24');
        self::assertSame('80-84,443', $rule->port());
        self::assertSame('192.0.2.0/24', $rule->sourceIp());
        self::assertSame('2001:db8::/64', (new FirewallRule('80', '', 'tcp', '2001:db8::2/64'))->sourceIp());
        self::assertSame('::1', (new FirewallRule('80', '', 'tcp', '::1/128'))->sourceIp());
        self::assertSame('192.0.2.1', (new FirewallRule('80', '', 'tcp', '192.0.2.1/32'))->sourceIp());
    }

    public function testPortCountUsesOnlyDistinctActivePorts(): void
    {
        $tcp = new FirewallRule('custom', '80,443,8000-8010', 'tcp', '0.0.0.0/0');
        $udp = new FirewallRule('custom', '443,8005-8012', 'udp', '::/0');
        $tcp->toggle();
        self::assertSame(13, Firewall::portCount([$tcp, $udp]));
        $udp->toggle();
        self::assertSame(15, Firewall::portCount([$tcp, $udp]));
    }

    public function testExplicitIpv4SourceIsNotExpandedToIpv6(): void
    {
        $executor = $this->createMock(CommandExecutor::class);
        $executor->expects(self::exactly(2))->method('execute')->willReturnCallback(static function (Command $command): void {
            self::assertStringContainsString('0.0.0.0/0', $command->command());
            self::assertStringContainsString('20:21', $command->command());
        });
        $firewall = new Firewall($executor);
        $rule = new FirewallRule('20-21', '', 'tcp', '0.0.0.0/0');
        $firewall->allow($rule);
        $firewall->remove($rule);
    }

    public function testStatusDistinguishesUnknownAndDisabled(): void
    {
        $executor = $this->createMock(CommandExecutor::class);
        $replies = ["Status: active\n\nTo Action From", 'Status: inactive', 'Unknown'];
        $executor->expects(self::exactly(3))->method('execute')->willReturnCallback(static function (Command $command) use (&$replies): void {
            $command->setOutput(array_shift($replies));
        });
        $firewall = new Firewall($executor);
        self::assertTrue($firewall->active());
        self::assertFalse($firewall->active());
        self::assertNull($firewall->active());
    }

    /** @dataProvider invalidRules */
    public function testInvalidRules(string $ports, string $source): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new FirewallRule('custom', $ports, 'tcp', $source);
    }

    public static function invalidRules(): iterable
    {
        yield ['0', '192.0.2.1'];
        yield ['1-2,3-4,5-6,7-8,9-10,11-12,13-14,15-16', '192.0.2.1'];
        yield ['80', '192.0.2.1/00'];
        yield ['60000-65536', '192.0.2.1'];
        yield ['80,90-85', '192.0.2.1'];
        yield ['80', '192.0.2.300'];
        yield ['80', '192.0.2.1/33'];
        yield ['80', '::1/129'];
    }
}
