<?php

declare(strict_types=1);

namespace Phil\DelegatedAccountsBundle\Tests\Unit;

use DateInterval;
use DateTimeZone;
use Doctrine\DBAL\DriverManager;
use Phil\DelegatedAccounts\ActingChain;
use Phil\DelegatedAccountsBundle\Infrastructure\Console\PurgeSessionsCommand;
use Phil\DelegatedAccountsBundle\Infrastructure\Doctrine\DbalActingStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(PurgeSessionsCommand::class)]
final class PurgeSessionsCommandTest extends TestCase
{
    public function testTheChainsOlderThanTheLifetimeAreForgotten(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $clock = new MockClock('2026-12-01 09:00:00', new DateTimeZone('UTC'));
        $sessions = new DbalActingStore($connection, $clock);
        $manager = $connection->createSchemaManager();
        $manager->migrateSchema($sessions->configureSchema($manager->introspectSchema()));

        $sessions->save(new ActingChain('old', 'parent', ['child']));
        $clock->modify('+1 day');
        $sessions->save(new ActingChain('recent', 'parent', ['child']));
        $clock->modify('+30 days');

        $application = new Application();
        $application->addCommand(new PurgeSessionsCommand($sessions, $clock, new DateInterval('P30D')));

        $tester = new CommandTester($application->find('phil:delegated-accounts:purge-sessions'));

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertStringContainsString('1 acting chain(s) forgotten.', $tester->getDisplay());
        self::assertNull($sessions->load('old'));
        self::assertNotNull($sessions->load('recent'));
    }
}
