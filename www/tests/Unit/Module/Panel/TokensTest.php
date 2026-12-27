<?php

declare(strict_types=1);

namespace App\Tests\Unit\Module\Panel;

use App\Module\Panel\Entity\ApiToken;
use App\Module\Panel\Entity\User;
use App\Module\Panel\Service\Tokens;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;

final class TokensTest extends TestCase
{
    /** @dataProvider invalidInputs */
    public function testInvalidInputNeverReachesStorage(string $label, string $days): void
    {
        $manager = $this->createMock(EntityManagerInterface::class);
        $manager->expects(self::never())->method('persist');
        $manager->expects(self::never())->method('flush');

        $this->expectException(\InvalidArgumentException::class);
        (new Tokens($manager))->create(new User(), $label, $days);
    }

    public static function invalidInputs(): iterable
    {
        yield 'blank label' => ['   ', '1'];
        yield 'long label' => [str_repeat('ü', 129), '1'];
        yield 'negative duration' => ['CI', '-1'];
        yield 'fractional duration' => ['CI', '1.5'];
        yield 'over ten years' => ['CI', '3651'];
    }

    public function testCopyUsesOwnerAndRejectsExpiredCredentials(): void
    {
        $owner = new User();
        $row = null;
        $manager = $this->createMock(EntityManagerInterface::class);
        $manager->expects(self::once())->method('persist')->willReturnCallback(
            static function (ApiToken $token) use (&$row): void {
                $row = $token;
            }
        );
        $service = new Tokens($manager);
        $plain = $service->create($owner, ' CI ', '0', ['read']);
        self::assertSame('CI', $row->description());
        self::assertNull($row->expires());
        self::assertNotSame($plain, $row->encrypted());

        $repository = $this->createMock(EntityRepository::class);
        $repository->expects(self::exactly(2))->method('findOneBy')
            ->with(['uuid' => $row->uuid(), 'user' => $owner])->willReturn($row);
        $manager->method('getRepository')->with(ApiToken::class)->willReturn($repository);

        self::assertSame($plain, $service->copy($row->uuid(), $owner));
        $row->setExpiresAt(new \DateTimeImmutable('2000-01-01'));
        self::assertNull($service->copy($row->uuid(), $owner));
    }
}
