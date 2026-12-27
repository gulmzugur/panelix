<?php

declare(strict_types=1);

namespace App\Tests\Unit\Module\Mail;

use App\Module\Mail\Service\MailHelperClient;
use App\Module\Mail\Service\MailQueueParser;
use App\Shared\System\CommandExecutor;
use PHPUnit\Framework\TestCase;

final class MailQueueParserTest extends TestCase
{
    public function testMessageIdentifiersExcludeStatusMarkers(): void
    {
        $parser = new MailQueueParser();
        $entries = $parser->parse(<<<'QUEUE'
            ABC123*  12 Mon Feb  2 08:00:10 sender@example.org
                recipient@test.example

            DEF456!  20 Mon Feb  2 08:01:12 sender@example.org
                (delivery delayed)
                other@test.example

            4xT2hM3q7yZ5pQ#  30 Mon Feb  2 08:02:00 sender@example.org
                third@test.example
            QUEUE);

        self::assertSame(['ABC123', 'DEF456', '4xT2hM3q7yZ5pQ'], array_column($entries, 'message'));
        self::assertSame(['other@test.example'], $entries[1]['recipients']);
        self::assertSame('delivery delayed', $entries[1]['reason']);
        self::assertSame([], $parser->parse('Mail queue is empty'));
    }

    public function testSingleMessageCannotSelectTheWholeQueue(): void
    {
        $commands = $this->createMock(CommandExecutor::class);
        $commands->expects(self::never())->method('execute');
        $this->expectException(\InvalidArgumentException::class);
        (new MailHelperClient($commands))->deleteQueueMessage('ALL');
    }
}
