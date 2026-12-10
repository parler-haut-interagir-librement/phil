<?php

declare(strict_types=1);

namespace Phil\EasyReadBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use InvalidArgumentException;
use JsonException;
use Override;
use Phil\EasyRead\ContentRef;
use Phil\EasyRead\Identifier;
use Phil\EasyRead\Level;
use Phil\EasyRead\Review;
use Phil\EasyRead\ReviewerRole;
use Phil\EasyRead\Text;
use Phil\EasyReadBundle\Application\Exception\EasyReadBundleExceptionInterface;
use Phil\EasyReadBundle\Application\Exception\StoredVersionUnreadable;
use Phil\EasyReadBundle\Application\Exception\ValidationConflict;
use Phil\EasyReadBundle\Infrastructure\Doctrine\DbalEasyReadStore;
use Phil\EasyReadBundle\Infrastructure\Doctrine\EasyReadTables;
use Phil\EasyReadBundle\Tests\Unit\Fixture\DbalStoreTestCase;
use Phil\EasyReadBundle\Tests\Unit\Fixture\RowAlteringConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(DbalEasyReadStore::class)]
#[CoversClass(EasyReadTables::class)]
#[CoversClass(StoredVersionUnreadable::class)]
#[CoversClass(ValidationConflict::class)]
final class DbalEasyReadStoreTest extends DbalStoreTestCase
{
    private ?Connection $connection = null;

    public function testTheTablesAreNamedAfterThePrefix(): void
    {
        self::assertSame('phil_easy_read_version', EasyReadTables::versions());
        self::assertSame('phil_easy_read_review', EasyReadTables::reviews());
        self::assertSame('club_version', EasyReadTables::versions('club_'));
        self::assertSame('club_review', EasyReadTables::reviews('club_'));
        self::assertSame([self::PREFIX.'review', self::PREFIX.'version'], $this->connection()->fetchFirstColumn("SELECT name FROM sqlite_master WHERE type = 'table' ORDER BY name"));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function wrongPrefixes(): iterable
    {
        yield 'empty' => [''];
        yield 'a capital' => ['Club_'];
        yield 'a digit first' => ['1club_'];
        yield 'a dash' => ['club-'];
        yield 'a line end after it' => ["club_\n"];
        yield 'too long' => ['c'.str_repeat('a', 40)];
    }

    #[DataProvider('wrongPrefixes')]
    public function testAWrongPrefixIsRefused(string $prefix): void
    {
        $this->expectExceptionObject(new InvalidArgumentException('A table prefix is a lowercase letter then up to 39 lowercase letters, digits or "_".'));

        EasyReadTables::versions($prefix);
    }

    public function testTheLongestPrefixIsAccepted(): void
    {
        self::assertSame('c'.str_repeat('a', 39).'review', EasyReadTables::reviews('c'.str_repeat('a', 39)));
    }

    public function testTheSlotNamesTheContentItemTheLevelAndTheLocale(): void
    {
        $slot = EasyReadTables::slot(new ContentRef('page', '7'), Level::EasyRead, 'fr');

        self::assertSame(hash('sha256', "page:7\neasy-read\nfr"), $slot);
        self::assertNotSame($slot, EasyReadTables::slot(new ContentRef('page', '7'), Level::PlainLanguage, 'fr'));
    }

    public function testATableAlreadyThereIsKept(): void
    {
        $schema = EasyReadTables::configure(Schema::editor()->create(), 'club_');
        $again = EasyReadTables::configure($schema, 'club_');

        self::assertCount(2, $again->getTables());
        self::assertTrue($again->hasTable('club_version'));
        self::assertTrue($again->hasTable('club_review'));
    }

    public function testOnMySqlTheIdentifiersCompareByteByByteAndTheTextHoldsALongBody(): void
    {
        $sql = implode("\n", EasyReadTables::configure(Schema::editor()->create(), 'club_', new MySQLPlatform())->toSql(new MySQLPlatform()));

        foreach (['content_type', 'content_id', 'source_fingerprint', 'author', 'revised_by', 'withdrawn_by', 'reviewer'] as $column) {
            self::assertMatchesRegularExpression('/\b'.$column.' VARCHAR\(\d+\) CHARACTER SET utf8mb4 (NOT|DEFAULT) NULL COLLATE `utf8mb4_bin`/', $sql, $column);
        }

        self::assertMatchesRegularExpression('/\bid VARCHAR\(26\) NOT NULL/', $sql);
        self::assertStringContainsString('body MEDIUMTEXT NOT NULL', $sql);
        self::assertStringContainsString('barriers MEDIUMTEXT NOT NULL', $sql);
        self::assertStringContainsString('justifications MEDIUMTEXT NOT NULL', $sql);
        self::assertStringContainsString('UNIQUE INDEX club_version_slot (validated_slot)', $sql);
        self::assertStringContainsString('INDEX club_version_content (content_type, content_id, created_at)', $sql);
        self::assertStringContainsString('INDEX club_version_author (author)', $sql);
        self::assertStringContainsString('INDEX club_version_revised_by (revised_by)', $sql);
        self::assertStringContainsString('INDEX club_version_withdrawn_by (withdrawn_by)', $sql);
        self::assertStringContainsString('INDEX club_review_reviewer (reviewer)', $sql);
        self::assertStringContainsString('PRIMARY KEY (version_id, position)', $sql);
        self::assertStringNotContainsString('utf8mb4_bin', implode("\n", EasyReadTables::configure(Schema::editor()->create(), 'club_', new PostgreSQLPlatform())->toSql(new PostgreSQLPlatform())));
    }

    public function testEachColumnHasItsLengthAndOnlyTheOptionalOnesTakeNull(): void
    {
        $sql = implode("\n", EasyReadTables::configure(Schema::editor()->create(), 'club_', new PostgreSQLPlatform())->toSql(new PostgreSQLPlatform()));
        $member = Identifier::MAX_MEMBER_LENGTH;
        $line = Text::MAX_LINE;

        foreach ([
            'id VARCHAR(26) NOT NULL',
            'content_type VARCHAR(32) NOT NULL',
            "content_id VARCHAR({$member}) NOT NULL",
            'level VARCHAR(16) NOT NULL',
            'locale VARCHAR(35) NOT NULL',
            "audience VARCHAR({$line}) NOT NULL",
            'source_fingerprint VARCHAR(128) NOT NULL',
            "author VARCHAR({$member}) DEFAULT NULL",
            "revised_by VARCHAR({$member}) DEFAULT NULL",
            "disclosure VARCHAR({$line}) DEFAULT NULL",
            'status VARCHAR(16) NOT NULL',
            "withdrawn_by VARCHAR({$member}) DEFAULT NULL",
            "withdrawal_reason VARCHAR({$line}) DEFAULT NULL",
            'validated_slot VARCHAR(64) DEFAULT NULL',
            'version_id VARCHAR(26) NOT NULL',
            "reviewer VARCHAR({$member}) DEFAULT NULL",
            'role VARCHAR(16) NOT NULL',
        ] as $column) {
            self::assertStringContainsString($column, $sql);
        }
    }

    public function testTheJsonColumnsKeepTheirCharactersAsTheyAre(): void
    {
        $id = $this->reviewedDraft();

        self::assertSame(
            '["Phrases longues","Le français n’est pas leur première langue"]',
            $this->connection()->fetchOne('SELECT barriers FROM '.EasyReadTables::versions(self::PREFIX).' WHERE id = ?', [$id]),
        );
    }

    public function testBarriersNestedDeeperThanAListAreUnreadable(): void
    {
        $id = $this->reviewedDraft();
        $this->connection()->executeStatement('UPDATE '.EasyReadTables::versions(self::PREFIX).' SET barriers = \'[["Long words"]]\'');

        try {
            $this->store->find($id);
            self::fail('The row was read.');
        } catch (StoredVersionUnreadable $storedVersionUnreadable) {
            self::assertInstanceOf(JsonException::class, $storedVersionUnreadable->getPrevious());
        }
    }

    public function testAVersionReadsItsOwnReviewsOnlyAndNothingWhenItIsMissing(): void
    {
        $id = $this->reviewedDraft();
        $this->reviewedDraft();
        $connection = $this->connection();
        self::assertInstanceOf(RowAlteringConnection::class, $connection);
        $connection->readsSinceLastTime();

        self::assertCount(1, $this->store->find($id)->reviews ?? []);
        self::assertSame([2, 2], $connection->readsSinceLastTime());

        self::assertNull($this->store->find('01J00000000000000000000000'));
        self::assertSame([1, 0], $connection->readsSinceLastTime());
    }

    public function testAnInstantIsWrittenInUtcToTheSecondAndReadBack(): void
    {
        self::assertSame('2026-06-01 12:30:15', EasyReadTables::write(new DateTimeImmutable('2026-06-01 08:30:15.75-04:00')));
        self::assertSame('2026-06-01 12:30:15 UTC', EasyReadTables::read('2026-06-01 12:30:15.000000', 'club_version', 'created_at')->format('Y-m-d H:i:s T'));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function wrongInstants(): iterable
    {
        yield 'null' => [null];
        yield 'a number' => [1_780_000_000];
        yield 'not a date' => ['yesterday'];
    }

    #[DataProvider('wrongInstants')]
    public function testAnInstantTheBundleNeverWritesIsUnreadable(mixed $value): void
    {
        $this->expectExceptionObject(StoredVersionUnreadable::column('club_version', 'created_at'));

        EasyReadTables::read($value, 'club_version', 'created_at');
    }

    /**
     * @return iterable<string, array{string, string|null, string}>
     */
    public static function wrongRows(): iterable
    {
        yield 'a level' => ['version', "level = 'simple'", 'level'];
        yield 'a status' => ['version', "status = 'lost'", 'status'];
        yield 'barriers not in JSON' => ['version', "barriers = '['", 'barriers'];
        yield 'barriers keyed' => ['version', 'barriers = \'{"a": "Long words"}\'', 'barriers'];
        yield 'barriers not strings' => ['version', "barriers = '[7]'", 'barriers'];
        yield 'barriers not a list' => ['version', "barriers = '\"Long words\"'", 'barriers'];
        yield 'justifications as a list' => ['version', 'justifications = \'["kept"]\'', 'justifications'];
        yield 'a created_at' => ['version', "created_at = 'soon'", 'created_at'];
        yield 'an updated_at' => ['version', "updated_at = 'soon'", 'updated_at'];
        yield 'a role' => ['review', "role = 'owner'", 'role'];
        yield 'a reviewed_at' => ['review', "reviewed_at = 'soon'", 'reviewed_at'];
    }

    #[DataProvider('wrongRows')]
    public function testARowTheBundleNeverWritesIsUnreadable(string $table, string $change, string $column): void
    {
        $id = $this->reviewedDraft();
        $name = 'version' === $table ? EasyReadTables::versions(self::PREFIX) : EasyReadTables::reviews(self::PREFIX);
        $this->connection()->executeStatement('UPDATE '.$name.' SET '.$change);

        try {
            $this->store->find($id);
            self::fail('The row was read.');
        } catch (StoredVersionUnreadable $storedVersionUnreadable) {
            self::assertInstanceOf(EasyReadBundleExceptionInterface::class, $storedVersionUnreadable);
            self::assertSame(\sprintf('The column "%s" of the table "%s" holds a value the bundle does not write.', $column, $name), $storedVersionUnreadable->getMessage());
        }
    }

    /**
     * @return iterable<string, array{string, mixed, string}>
     */
    public static function wrongValues(): iterable
    {
        yield 'a null body' => ['body', null, 'phil_easy_read_t_version'];
        yield 'a numeric author' => ['author', 7, 'phil_easy_read_t_version'];
        yield 'a numeric identifier' => ['id', 7, 'phil_easy_read_t_version'];
        yield 'a numeric comment' => ['comment', 7, 'phil_easy_read_t_review'];
        yield 'a numeric version of a review' => ['version_id', 7, 'phil_easy_read_t_review'];
    }

    #[DataProvider('wrongValues')]
    public function testAValueOfAnotherTypeIsUnreadable(string $column, mixed $value, string $table): void
    {
        $id = $this->reviewedDraft();
        $connection = $this->connection();
        self::assertInstanceOf(RowAlteringConnection::class, $connection);
        $connection->column = $column;
        $connection->value = $value;

        $this->expectExceptionObject(StoredVersionUnreadable::column($table, $column));

        $this->store->find($id);
    }

    public function testAContentItemOrAnAudienceTheLibraryRefusesIsUnreadable(): void
    {
        $id = $this->reviewedDraft();
        $this->connection()->executeStatement('UPDATE '.EasyReadTables::versions(self::PREFIX)." SET barriers = '[]'");

        $this->expectExceptionObject(new StoredVersionUnreadable(\sprintf('A row of the table "%s" holds a content item or an audience the library refuses.', EasyReadTables::versions(self::PREFIX))));

        $this->store->find($id);
    }

    public function testAnApprovalReadFromAnIntegerIsABoolean(): void
    {
        $id = $this->reviewedDraft();

        self::assertSame([false], array_map(static fn (Review $review): bool => $review->approved, $this->store->find($id)->reviews ?? []));
        self::assertEquals([0], $this->connection()->fetchFirstColumn('SELECT approved FROM '.EasyReadTables::reviews(self::PREFIX)));
    }

    public function testASaveRunsInASavepointOfTheApplicationsTransaction(): void
    {
        $connection = $this->connection();
        $connection->beginTransaction();

        $version = $this->easyRead->draft('ana', $this->page, 'r1', Level::PlainLanguage, 'fr', $this->audience, self::PLAIN);
        $connection->rollBack();

        self::assertNull($this->store->find($version->id));
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->connection?->close();
        $this->connection = null;
    }

    #[Override]
    protected function connection(): Connection
    {
        return $this->connection ??= self::createTables(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true, 'wrapperClass' => RowAlteringConnection::class]));
    }

    private function reviewedDraft(): string
    {
        $version = $this->easyRead->draft('ana', $this->page, 'r1', Level::PlainLanguage, 'fr', $this->audience, self::PLAIN);
        $this->easyRead->submit($version->id);
        $this->easyRead->review('bob', $version->id, ReviewerRole::Editor, false, 'Non.');

        return $version->id;
    }
}
