<?php

declare(strict_types=1);

namespace App\Tests\Unit\Module\Operation;

use App\Module\Operation\Entity\Operation;
use App\Module\Operation\Exception\Cancelled;
use App\Module\Operation\Handler\Context;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Query\QueryBuilder;
use PHPUnit\Framework\TestCase;

final class ContextTest extends TestCase
{
    private function context(Connection $connection): Context
    {
        $operation = $this->createMock(Operation::class);
        $operation->method('id')->willReturn(17);
        $operation->method('leaseOwner')->willReturn('worker-1');
        $connection->method('createQueryBuilder')->willReturnCallback(
            static fn () => new QueryBuilder($connection)
        );

        return new Context($connection, $operation);
    }

    /** @dataProvider progressValues */
    public function testProgressIsBoundedBeforeWriting(int $value, int $expected): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::once())->method('executeStatement')
            ->with(self::stringContains('progress'), self::callback(
                static fn (array $values): bool => reset($values) === $expected
                    && $values['id'] === 17 && $values['owner'] === 'worker-1'
            ))->willReturn(1);
        $connection->expects(self::never())->method('fetchOne');

        $this->context($connection)->progress($value);
    }

    public static function progressValues(): iterable
    {
        yield 'negative' => [-1, 0];
        yield 'in progress' => [42, 42];
        yield 'above maximum' => [101, 100];
    }

    public function testLostLeaseStopsTheWorker(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::once())->method('executeStatement')->willReturn(0);
        $connection->expects(self::once())->method('fetchOne')->willReturn(false);

        $this->expectException(Cancelled::class);
        $this->context($connection)->heartbeat();
    }

    public function testUnchangedStageDoesNotCancelAnActiveWorker(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::once())->method('executeStatement')->willReturn(0);
        $connection->expects(self::once())->method('fetchOne')->willReturn(1);
        $context = $this->context($connection);

        self::assertSame($context, $context->stage('upload'));
    }
}
