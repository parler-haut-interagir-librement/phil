<?php

declare(strict_types=1);

namespace Phil\Migration\Tests\Unit;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Override;
use Phil\Migration\AnnouncingMigrator;
use Phil\Migration\Release;
use Phil\Migration\Tests\Unit\Fixtures\Deployer;
use Phil\Migration\Tests\Unit\Fixtures\Deployment\Version1Altered;
use Phil\Migration\Tests\Unit\Fixtures\Deployment\Version2Noted;
use Phil\Migration\Tests\Unit\Fixtures\Deployment\Version3Transactional;
use Phil\Migration\Tests\Unit\Fixtures\MemoryPendingAnnouncements;
use Phil\Migration\Tests\Unit\Fixtures\RecordingLogger;
use Phil\Migration\Tests\Unit\Fixtures\RecordingPublisher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * What waits, and what is sent, from one run to the next.
 */
#[CoversClass(AnnouncingMigrator::class)]
final class AnnouncingMigratorTest extends TestCase
{
    private const string CALENDAR = "Le calendrier\nÉté comme hiver.\nhttps://example.com/calendrier";

    private Connection $connection;

    private RecordingPublisher $publisher;

    private RecordingLogger $logger;

    private MemoryPendingAnnouncements $pending;

    private Deployer $deployer;

    #[Override]
    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $this->publisher = new RecordingPublisher();
        $this->logger = new RecordingLogger();
        $this->pending = new MemoryPendingAnnouncements();
        $this->deployer = new Deployer($this->publisher, $this->pending, $this->logger);
    }

    #[Override]
    protected function tearDown(): void
    {
        Version2Noted::$note = '* Première écriture.';
        Version2Noted::$breaksDown = false;
        Version3Transactional::$breaks = false;
    }

    public function testWhatWaitsGoesWithTheRunThatSucceedsInTheOrderOfTheVersions(): void
    {
        $this->failTheThird();
        self::assertSame([Version1Altered::class, Version2Noted::class], $this->pending->versions());

        // The second is run again on its own, before the third: it comes after the first all the same.
        $this->deployer->revert($this->connection, [Version2Noted::class]);
        $this->publisher->published = [];
        Version2Noted::$note = '* Seconde écriture.';
        $this->deployer->migrate($this->connection);

        self::assertSame([
            ['alice', "* Nouvelle carte 🎲.\n* Seconde écriture.\n* Troisième."],
            ['news', self::CALENDAR],
        ], $this->publisher->published);
        self::assertSame([], $this->pending->releases);
        self::assertSame([], $this->logger->logged);
    }

    public function testAMigrationRunAgainReplacesWhatItLeft(): void
    {
        $this->pending->releases = [
            'App\Version9' => new Release([['fr' => '* Neuvième.']]),
            Version1Altered::class => new Release([['fr' => '* Vieille carte.']]),
            Version2Noted::class => new Release([['fr' => '* Vieille note.']]),
        ];
        Version2Noted::$note = '';
        $this->failTheThird();

        self::assertEquals([
            'App\Version9' => new Release([['fr' => '* Neuvième.']]),
            Version1Altered::class => new Release([['fr' => '* Nouvelle carte 🎲.']]),
        ], $this->pending->releases);

        Version3Transactional::$breaks = false;
        $this->pending->releases[Version3Transactional::class] = new Release([['fr' => '* Vieille troisième.']]);
        $this->deployer->migrate($this->connection);

        self::assertSame([['alice', "* Neuvième.\n* Nouvelle carte 🎲.\n* Troisième."]], $this->publisher->published);
    }

    public function testAMigrationRunAgainThatNoLongerAnnouncesTakesItsNoteBack(): void
    {
        $this->pending->releases = [Version2Noted::class => new Release([['fr' => '* Vieille note.']])];
        Version2Noted::$note = '';
        $this->deployer->migrate($this->connection);

        self::assertSame([['alice', "* Nouvelle carte 🎲.\n* Troisième."]], $this->publisher->published);
    }

    public function testARunThatOnlyRevertsNeverSendsWhatWaits(): void
    {
        $this->failTheThird();
        $this->deployer->revert($this->connection, [Version2Noted::class]);

        self::assertSame([['alice', '* Retirée.']], $this->publisher->published);
        self::assertSame([Version1Altered::class], $this->pending->versions());

        $this->deployer->revert($this->connection, [Version1Altered::class], dryRun: true);
        self::assertSame([Version1Altered::class], $this->pending->versions());

        $this->deployer->revert($this->connection, [Version1Altered::class]);
        self::assertSame([['alice', '* Retirée.']], $this->publisher->published);
        self::assertSame([], $this->pending->releases);
        self::assertSame(3, $this->pending->writes);
    }

    public function testAFailedRunThatRevertsForgetsWhatItReverted(): void
    {
        $this->deployer->migrate($this->connection);
        $this->publisher->published = [];
        $this->pending->releases = [Version1Altered::class => new Release([['fr' => '* Un.']]), Version3Transactional::class => new Release([['fr' => '* Trois.']])];
        $waiting = [Version1Altered::class => new Release([['fr' => '* Un.']]), Version3Transactional::class => new Release([['fr' => '* Trois.']])];
        Version2Noted::$breaksDown = true;

        try {
            $this->deployer->revert($this->connection, [Version3Transactional::class, Version2Noted::class], allOrNothing: true);
            self::fail('The run did not fail.');
        } catch (RuntimeException) {
            self::assertEquals($waiting, $this->pending->releases);
        }

        try {
            $this->deployer->revert($this->connection, [Version3Transactional::class, Version2Noted::class]);
            self::fail('The run did not fail.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame('Broken down.', $runtimeException->getMessage());
        }

        self::assertSame([Version1Altered::class], $this->pending->versions());
        self::assertSame([], $this->publisher->published);
        self::assertSame([], $this->logger->logged);
    }

    public function testADryRunLeavesWhatWaits(): void
    {
        $this->pending->releases = ['App\Version0' => new Release([['fr' => '* Zéro.']])];
        $waiting = ['App\Version0' => new Release([['fr' => '* Zéro.']])];
        Version3Transactional::$breaks = false;
        $this->connection->executeStatement('CREATE TABLE phil_migration_test (id INTEGER)');
        $this->deployer->migrate($this->connection, dryRun: true);
        Version3Transactional::$breaks = true;

        try {
            $this->deployer->migrate($this->connection, dryRun: true);
            self::fail('The run did not fail.');
        } catch (RuntimeException) {
        }

        self::assertEquals($waiting, $this->pending->releases);
        self::assertSame(0, $this->pending->uses);
        self::assertSame([], $this->publisher->published);
    }

    public function testAFailedRunThatLeavesNothingWritesNothing(): void
    {
        $this->deployer->migrate($this->connection);
        self::assertSame([1, 0], [$this->pending->uses, $this->pending->writes]);

        $this->deployer->revert($this->connection, [Version3Transactional::class]);
        self::assertSame([2, 0], [$this->pending->uses, $this->pending->writes]);

        $this->failTheThird();
        self::assertSame([2, 0], [$this->pending->uses, $this->pending->writes]);
    }

    public function testAFailureToKeepIsLoggedAndTheMigrationsErrorStands(): void
    {
        $this->pending->writingBreaks = true;
        $this->failTheThird();

        self::assertSame(['error The announcements of '.Version1Altered::class.', '.Version2Noted::class.' are lost, they could not be kept for the next run: Not written.'], $this->logger->logged);
        self::assertSame('Not written.', $this->logger->exceptions[0]->getMessage());
        self::assertSame([], $this->publisher->published);
    }

    public function testWhatCannotBeTakenIsNotSentAndStillWaits(): void
    {
        $this->pending->releases = ['App\Version0' => new Release([['fr' => '* Zéro.']])];
        $waiting = ['App\Version0' => new Release([['fr' => '* Zéro.']])];
        $this->pending->writingBreaks = true;

        $this->deployer->migrate($this->connection);

        self::assertSame([
            ['alice', "* Nouvelle carte 🎲.\n* Première écriture.\n* Troisième."],
            ['news', self::CALENDAR],
        ], $this->publisher->published);
        self::assertEquals($waiting, $this->pending->releases);
        self::assertSame(['error The announcements that wait since a failed run could not be taken, and are not sent: Not written.'], $this->logger->logged);
        self::assertSame('Not written.', $this->logger->exceptions[0]->getMessage());
    }

    public function testWhatCannotBeForgottenIsLoggedAndTheRunDownGoesOn(): void
    {
        $this->deployer->migrate($this->connection);
        $this->publisher->published = [];
        $this->pending->readingBreaks = true;
        $this->deployer->revert($this->connection, [Version2Noted::class]);

        self::assertSame(['error The announcements of '.Version2Noted::class.', reverted, may still wait: Not read.'], $this->logger->logged);
        self::assertSame([['alice', '* Retirée.']], $this->publisher->published);
    }

    /**
     * A deployment whose third migration fails.
     */
    private function failTheThird(): void
    {
        Version3Transactional::$breaks = true;

        try {
            $this->deployer->migrate($this->connection);
            self::fail('The run did not fail.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame('Broken.', $runtimeException->getMessage());
        }

        Version3Transactional::$breaks = false;
    }
}
