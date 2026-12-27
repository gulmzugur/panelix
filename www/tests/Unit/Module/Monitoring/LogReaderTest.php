<?php

declare(strict_types=1);

namespace App\Tests\Unit\Module\Monitoring;

use App\Module\Monitoring\Service\LogReader;
use App\Module\Site\Entity\Domain;
use App\Shared\System\Command;
use App\Shared\System\CommandExecutor;
use PHPUnit\Framework\TestCase;

final class LogReaderTest extends TestCase
{
    public function testLogOffsetsPreserveWhitespaceAndSignalRotation(): void
    {
        $executor = $this->createMock(CommandExecutor::class);
        $text = " satır \n";
        $executor->method('execute')->willReturnCallback(static function (Command $command) use ($text): void {
            $command->setOutput('LogFileSize' === $command->name() ? (string) strlen($text) : base64_encode($text));
        });
        $reader = new LogReader($executor);
        self::assertSame(['offset' => strlen($text), 'content' => $text, 'truncated' => true], $reader->tailSince('/var/log/syslog', 120));
        self::assertSame(['offset' => strlen($text), 'content' => '', 'truncated' => false], $reader->tailSince('/var/log/syslog', strlen($text)));
    }

    public function testLogChunkEndsBeforeAnIncompleteCharacter(): void
    {
        $executor = $this->createMock(CommandExecutor::class);
        $executor->method('execute')->willReturnCallback(static function (Command $command): void {
            $command->setOutput('LogFileSize' === $command->name() ? '262145' : base64_encode(str_repeat('a', 262143)."\xc3"));
        });
        $chunk = (new LogReader($executor))->tailSince('/var/log/syslog');
        self::assertSame(262143, $chunk['offset']);
        self::assertSame($chunk['offset'], strlen($chunk['content']));
    }

    public function testLogReadsRejectInvalidScopeBeforeExecution(): void
    {
        $executor = $this->createMock(CommandExecutor::class);
        $executor->expects(self::never())->method('execute');
        $reader = new LogReader($executor);
        $site = new Domain();
        $site->setUser('root');
        self::assertNull($reader->tailDomain($site, 'access', 0));
        $site->setUser('example');
        self::assertNull($reader->tailDomain($site, 'auth', 0));
        $this->expectException(\InvalidArgumentException::class);
        $reader->tailSince('/home/example/logs/nginx/access.log');
    }
}
