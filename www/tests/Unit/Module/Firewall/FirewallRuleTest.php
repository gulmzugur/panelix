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
    public function testLiveRulesKeepOrderFamilyAndProtection(): void
    {
        $data = Firewall::parseInventory(<<<'UFW'
Status: active
Default: deny (incoming), allow (outgoing), deny (routed)
22/tcp                      ALLOW IN    Anywhere
80,443,8443/tcp (Panelix)   ALLOW IN    Anywhere
443/udp (Panelix (v6))      ALLOW IN    Anywhere (v6)
25,465,587,993/tcp          ALLOW IN    Anywhere  # Panelix Mail
2222/tcp                    ALLOW IN    Anywhere
5000:5010/udp               DENY IN     192.0.2.0/24
443/tcp                     ALLOW OUT   Anywhere
UFW, []);
        self::assertTrue($data['ufwActive']);
        self::assertSame(9, $data['portCount']);
        $rows = $data['rules'];
        self::assertCount(7, $rows);
        self::assertSame([false, true, false, false, false, false, false], array_column($rows, 'locked'));
        self::assertSame('Panelix', $rows[2]['name']);
        self::assertSame('::/0', $rows[2]['source']);
        self::assertSame('Panelix Mail', $rows[3]['name']);
        self::assertSame('5000-5010', $rows[5]['port']);
        self::assertFalse($rows[6]['manageable']);
    }

    public function testPanelPortIsProtectedEvenInRangesAndPausedEntries(): void
    {
        $paused = new FirewallRule('custom', '8443', 'tcp', '::/0');
        $rows = Firewall::parseInventory("Status: active\n8443/tcp ALLOW IN Anywhere\n80,8440:8450/tcp ALLOW IN 192.0.2.1\n22/tcp ALLOW IN Anywhere", [$paused])['rules'];
        self::assertSame([false, false, true, false], array_column($rows, 'manageable'));
        $executor = $this->createMock(CommandExecutor::class);
        $executor->expects(self::never())->method('execute');
        $this->expectException(\InvalidArgumentException::class);
        (new Firewall($executor))->remove($paused);
    }

    public function testSavedRuleIsMergedAndMissingPermissionIsNotShownAsLive(): void
    {
        $saved = new FirewallRule('custom', '4567', 'tcp', '192.0.2.1');
        $saved->toggle();
        $rows = Firewall::parseInventory("Status: active\n4567/tcp ALLOW IN 192.0.2.1", [$saved])['rules'];
        self::assertCount(1, $rows);
        self::assertSame($saved, $rows[0]['entry']);
        self::assertTrue($rows[0]['live']);
        foreach (['Status: active', 'Status: inactive', ''] as $status) {
            $inventory = Firewall::parseInventory($status, [$saved]);
            self::assertFalse($inventory['rules'][0]['live']);
            self::assertSame(0, $inventory['portCount']);
        }
    }
}
