<?php

declare(strict_types=1);

namespace Phil\ConventionBundle\Tests\Unit\Infrastructure;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Phil\ConventionBundle\Infrastructure\Doctrine\ProgrammeSchemaListener;
use Phil\ConventionBundle\Infrastructure\Doctrine\ProgrammeTables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ProgrammeSchemaListener::class)]
final class ProgrammeSchemaListenerTest extends TestCase
{
    public function testTheTablesJoinTheSchemaOfTheirConnection(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $other = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $listener = new ProgrammeSchemaListener($connection);

        $theirs = $this->event($other);
        $listener->postGenerateSchema($theirs);

        self::assertSame([], $theirs->getSchema()->getTables());

        $ours = $this->event($connection);
        $listener->postGenerateSchema($ours);

        self::assertTrue($ours->getSchema()->hasTable(ProgrammeTables::SIGN_UPS));
        self::assertCount(4, $ours->getSchema()->getTables());
    }

    private function event(Connection $connection): GenerateSchemaEventArgs
    {
        $manager = self::createStub(EntityManagerInterface::class);
        $manager->method('getConnection')->willReturn($connection);

        return new GenerateSchemaEventArgs($manager, Schema::editor()->create());
    }
}
