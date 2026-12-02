<?php

declare(strict_types=1);

namespace Phil\PrivacyBundle\Tests\Unit\Infrastructure\Testing;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\ORM\Configuration;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Mapping\Driver\AttributeDriver;
use Phil\PrivacyBundle\Domain\Exception\InvalidPrivacyValue;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use Phil\PrivacyBundle\Infrastructure\Testing\AssertsRawErasure;
use Phil\PrivacyBundle\Infrastructure\Testing\PersonalColumns;
use Phil\PrivacyBundle\Infrastructure\Testing\PersonalValues;
use Phil\PrivacyBundle\Tests\Unit\Infrastructure\Doctrine\Fixture\Entity\Account;
use Phil\PrivacyBundle\Tests\Unit\Infrastructure\Doctrine\Fixture\Entity\Partner;
use Phil\PrivacyBundle\Tests\Unit\Infrastructure\Testing\Fixture\Entity\Guest;
use Phil\PrivacyBundle\Tests\Unit\Infrastructure\Testing\Fixture\Entity\Lodge;
use Phil\PrivacyBundle\Tests\Unit\Infrastructure\Testing\Fixture\Entity\Venue;
use Phil\PrivacyBundle\Tests\Unit\Infrastructure\Testing\Fixture\SqlEraser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\ExpectationFailedException;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

#[CoversTrait(AssertsRawErasure::class)]
#[CoversClass(PersonalColumns::class)]
#[CoversClass(PersonalValues::class)]
final class AssertsRawErasureTest extends TestCase
{
    use AssertsRawErasure;

    private Connection $connection;

    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $this->connection->executeStatement('CREATE TABLE member (id INTEGER PRIMARY KEY, subject TEXT NOT NULL, email TEXT, name TEXT, height REAL, deleted_at TEXT)');
        $this->connection->executeStatement("INSERT INTO member VALUES (1, 'ada', 'ada@example.com', 'Ada Lovelace', 1.65, NULL), (2, 'bob', 'bob@example.com', 'Bob', 1.8, NULL)");
    }

    public function testAnEraserThatOnlySoftDeletesFails(): void
    {
        $eraser = new SqlEraser($this->connection, ["UPDATE member SET deleted_at = '2026-12-01' WHERE subject = ?"], ['members' => ErasureEffect::Deleted]);

        $this->expectException(ExpectationFailedException::class);
        $this->expectExceptionMessageIsOrContains("The erasure left personal values in the raw rows:\nmember.email still holds \"ada@example.com\", reported deleted.\nmember.name still holds \"Ada Lovelace\", reported deleted.");

        self::assertErasureLeavesNoPersonalValue($this->connection, $eraser, DataSubject::fromString('ada'), $this->members());
    }

    public function testAnEraserThatDeletesTheRowPassesAndLeavesTheOthers(): void
    {
        $eraser = new SqlEraser($this->connection, ['DELETE FROM member WHERE subject = ?'], ['members' => ErasureEffect::Deleted]);

        $report = self::assertErasureLeavesNoPersonalValue($this->connection, $eraser, DataSubject::fromString('ada'), $this->members());

        self::assertSame('members', $report->module->value);
        self::assertSame(['bob@example.com'], $this->connection->fetchFirstColumn('SELECT email FROM member'));
    }

    public function testARedactionThatForgetsAColumnFailsOnThatColumnOnly(): void
    {
        $eraser = new SqlEraser($this->connection, ['UPDATE member SET name = NULL WHERE subject = ?'], ['members' => ErasureEffect::Redacted]);

        $this->expectException(ExpectationFailedException::class);
        $this->expectExceptionMessageIsOrContains("The erasure left personal values in the raw rows:\nmember.email still holds \"ada@example.com\", reported redacted.\nFailed");

        self::assertErasureLeavesNoPersonalValue($this->connection, $eraser, DataSubject::fromString('ada'), $this->members());
    }

    public function testAValueKeptInsideAReplacementSurvivesWhateverItsCase(): void
    {
        $before = self::personalValuesBefore($this->connection, $this->members());
        $this->connection->executeStatement("UPDATE member SET email = 'erased-ADA@EXAMPLE.COM', name = 'x' WHERE subject = 'ada'");

        self::assertSame(['member.email still holds "ada@example.com", reported pseudonymised.'], $before->survivorsAfter($this->connection, $this->report(ErasureEffect::Pseudonymised)));
    }

    public function testAValueMovedToAnotherRowSurvives(): void
    {
        $before = self::personalValuesBefore($this->connection, $this->members());
        $this->connection->executeStatement("UPDATE member SET email = NULL, name = NULL WHERE subject = 'ada'");
        $this->connection->executeStatement("UPDATE member SET name = 'Ada Lovelace' WHERE subject = 'bob'");

        self::assertSame(['member.name still holds "Ada Lovelace", reported deleted.'], $before->survivorsAfter($this->connection, $this->report(ErasureEffect::Deleted)));
    }

    public function testShortValuesAreLookedForWholeAndLongerOnesInside(): void
    {
        self::assertTrue(PersonalValues::holds('ab', 'ab'));
        self::assertFalse(PersonalValues::holds('xaby', 'ab'));
        self::assertFalse(PersonalValues::holds('xabcx', 'abc'));
        self::assertTrue(PersonalValues::holds('xABCDx', 'abcd'));
        self::assertTrue(PersonalValues::holds('abcd', 'ABCD'));
        self::assertFalse(PersonalValues::holds('abc', 'abcd'));
        self::assertSame(4, PersonalValues::CONTAINED_FROM);
    }

    public function testNumbersAreReadAsText(): void
    {
        $before = self::personalValuesBefore($this->connection, PersonalColumns::named('members', 'member', ['height'], ['subject' => 'ada']));
        $this->connection->executeStatement("UPDATE member SET height = 1.6 WHERE subject = 'ada'");
        self::assertSame([], $before->survivorsAfter($this->connection));

        $this->connection->executeStatement("UPDATE member SET height = 1.65 WHERE subject = 'bob'");
        self::assertSame(['member.height still holds "1.65".'], $before->survivorsAfter($this->connection));
    }

    public function testAStoreThatSurvivesOrAwaitsItsExpiryIsNotLookedAt(): void
    {
        $before = self::personalValuesBefore($this->connection, $this->members());

        self::assertNoPersonalValueSurvives($this->connection, $before, $this->report(ErasureEffect::Survives));
        self::assertNoPersonalValueSurvives($this->connection, $before, $this->report(ErasureEffect::AwaitsExpiry));
        self::assertCount(2, $before->survivorsAfter($this->connection, $this->report(ErasureEffect::Anonymised)));
    }

    public function testAStoreTheReportDoesNotNameFails(): void
    {
        $this->connection->executeStatement("DELETE FROM member WHERE subject = 'ada'");
        $before = PersonalValues::before($this->connection, $this->members());

        self::assertSame(
            ['The erasure report of "members" does not name the store "members".'],
            $before->survivorsAfter($this->connection, ErasureReport::of('members', ['other' => ErasureEffect::Deleted])),
        );
    }

    public function testWithoutAReportEveryStoreIsLookedAt(): void
    {
        $before = self::personalValuesBefore($this->connection, $this->members());
        $this->connection->executeStatement("UPDATE member SET deleted_at = '2026-12-01' WHERE subject = 'ada'");

        try {
            self::assertNoPersonalValueSurvives($this->connection, $before);
            self::fail('A soft-deleted row still holds its values.');
        } catch (ExpectationFailedException $expectationFailedException) {
            self::assertStringContainsString("member.email still holds \"ada@example.com\".\nmember.name still holds \"Ada Lovelace\".", $expectationFailedException->getMessage());
        }

        $this->expectException(ExpectationFailedException::class);
        $this->expectExceptionMessageIsOrContains('Soft deleted.');

        self::assertNoPersonalValueSurvives($this->connection, $before, null, 'Soft deleted.');
    }

    public function testRowsWithoutAPersonalValueProveNothing(): void
    {
        $this->connection->executeStatement("INSERT INTO member VALUES (3, 'cy', NULL, '', NULL, NULL)");
        $values = PersonalValues::before($this->connection, $this->members('cy'), PersonalColumns::named('archive', 'main.member', ['email'], ['subject' => 'ada']));

        self::assertSame(['members (member)'], $values->empty());

        $this->expectException(ExpectationFailedException::class);
        $this->expectExceptionMessageIsOrContains('The rows of the person hold no personal value in: members (member). Give the fixture a value in each column named');

        self::personalValuesBefore($this->connection, $this->members('cy'));
    }

    public function testATableOfASchemaAndEveryRowOfATableAreRead(): void
    {
        $before = PersonalValues::before($this->connection, PersonalColumns::named('everyone', 'main.member', ['email']));
        $this->connection->executeStatement("UPDATE member SET email = NULL WHERE subject = 'ada'");

        self::assertSame(['main.member.email still holds "bob@example.com".'], $before->survivorsAfter($this->connection));
    }

    public function testTheColumnsOfAStoreAreRefusedWhenMalformed(): void
    {
        foreach ([
            ['', 'member', ['email'], [], 'The store of personal columns cannot be empty'],
            [' ', 'member', ['email'], [], 'The store of personal columns cannot be empty'],
            ['members', ' ', ['email'], [], 'The table of the store "members" cannot be empty, nor its schema.'],
            ['members', 'main.', ['email'], [], 'The table of the store "members" cannot be empty, nor its schema.'],
            ['members', ' .member', ['email'], [], 'The table of the store "members" cannot be empty, nor its schema.'],
            ['members', 'member', [], [], 'The store "members" names no personal column of the table "member".'],
            ['members', 'member', ['email', ' '], [], 'The store "members" names a column of the table "member" with no name.'],
            ['members', 'member', ['email'], [' ' => 'ada'], 'The store "members" names a column of the table "member" with no name.'],
            ['members', 'member', ['email', 'name', 'email'], [], 'The store "members" names the column "email" twice.'],
        ] as [$store, $table, $columns, $rows, $message]) {
            try {
                PersonalColumns::named($store, $table, $columns, $rows);
                self::fail($message);
            } catch (InvalidPrivacyValue $refusal) {
                self::assertStringContainsString($message, $refusal->getMessage());
            }
        }

        $columns = PersonalColumns::named('members', 'member', ['email', 'name'], ['subject' => 'ada']);
        self::assertSame(['members', 'member', ['email', 'name'], ['subject' => 'ada']], [$columns->store, $columns->table, $columns->columns, $columns->subjectRows]);
    }

    public function testTheDeclaredColumnsOfAnEntityAreReadFromItsMapping(): void
    {
        $manager = $this->entityManager([\dirname(__DIR__).'/Doctrine/Fixture/Entity']);

        $account = PersonalColumns::declaredOn($manager, Account::class, subjectRows: ['id' => 1]);
        self::assertCount(1, $account);
        self::assertSame(['account', 'account', ['name', 'email_address', 'phone', 'nickname'], ['id' => 1]], [$account[0]->store, $account[0]->table, $account[0]->columns, $account[0]->subjectRows]);

        $partner = PersonalColumns::declaredOn($manager, Partner::class, 'partners');
        self::assertCount(1, $partner);
        self::assertSame('partners', $partner[0]->store);
        self::assertSame('account', $partner[0]->table);
    }

    public function testAJoinedInheritanceGivesOneStorePerTable(): void
    {
        $manager = $this->entityManager([__DIR__.'/Fixture/Entity']);

        $guest = PersonalColumns::declaredOn($manager, Guest::class, 'guests');

        self::assertSame([['guests', 'party', ['full_name']], ['guests', 'guest', ['phone']]], array_map(static fn (PersonalColumns $columns): array => [$columns->store, $columns->table, $columns->columns], $guest));
    }

    public function testAnEntityWithoutAMappedPersonalPropertyIsRefused(): void
    {
        $this->expectException(InvalidPrivacyValue::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('"%s" declares no mapped #[PersonalData] property.', Venue::class));

        PersonalColumns::declaredOn($this->entityManager([__DIR__.'/Fixture/Entity']), Venue::class);
    }

    public function testTheAssertionsAreCalledFromAnyTest(): void
    {
        foreach (['personalValuesBefore', 'assertNoPersonalValueSurvives', 'assertErasureLeavesNoPersonalValue'] as $method) {
            $reflection = new ReflectionMethod(AssertsRawErasure::class, $method);

            self::assertTrue($reflection->isPublic(), $method);
            self::assertTrue($reflection->isStatic(), $method);
        }
    }

    public function testEveryStoreIsReportedAndLookedAt(): void
    {
        $this->connection->executeStatement("INSERT INTO member VALUES (3, 'cy', NULL, '', NULL, NULL), (4, 'di', NULL, NULL, NULL, NULL)");
        $values = PersonalValues::before($this->connection, $this->members('cy'), $this->members('di'));
        self::assertSame(['members (member)', 'members (member)'], $values->empty());

        $before = PersonalValues::before($this->connection, PersonalColumns::named('first', 'member', ['email'], ['subject' => 'ada']), PersonalColumns::named('second', 'member', ['name'], ['subject' => 'ada']), PersonalColumns::named('third', 'member', ['email'], ['subject' => 'bob']));
        $effects = ['first' => ErasureEffect::Survives, 'second' => ErasureEffect::Deleted, 'third' => ErasureEffect::Deleted];
        self::assertSame(
            ['member.name still holds "Ada Lovelace", reported deleted.', 'member.email still holds "bob@example.com", reported deleted.'],
            $before->survivorsAfter($this->connection, ErasureReport::of('members', $effects)),
        );

        self::assertSame(
            ['The erasure report of "members" does not name the store "first".', 'member.email still holds "bob@example.com", reported deleted.'],
            $before->survivorsAfter($this->connection, ErasureReport::of('members', ['second' => ErasureEffect::Survives, 'third' => ErasureEffect::Deleted])),
        );
    }

    public function testASurvivorIsNamedOnceAndTheListIsIndexed(): void
    {
        $this->connection->executeStatement("INSERT INTO member VALUES (3, 'ada2', 'ada@example.com', 'Ada Lovelace', 1.65, NULL)");
        $before = PersonalValues::before($this->connection, PersonalColumns::named('members', 'member', ['email', 'name']));

        self::assertSame(
            [
                'member.email still holds "ada@example.com".',
                'member.name still holds "Ada Lovelace".',
                'member.email still holds "bob@example.com".',
                'member.name still holds "Bob".',
            ],
            $before->survivorsAfter($this->connection),
        );
    }

    public function testTheValuesOfTwoRowsAreKeptOnceEach(): void
    {
        $this->connection->executeStatement("INSERT INTO member VALUES (3, 'ada', 'ada@example.com', 'Ada Lovelace', 1.65, NULL)");
        $before = PersonalValues::before($this->connection, $this->members());

        self::assertSame(
            ['member.email still holds "ada@example.com", reported deleted.', 'member.name still holds "Ada Lovelace", reported deleted.'],
            $before->survivorsAfter($this->connection, $this->report(ErasureEffect::Deleted)),
        );
    }

    public function testATableWithADotAfterItsSchemaAndAReservedColumnAreRead(): void
    {
        $this->connection->executeStatement('CREATE TABLE "we.ird" ("group" TEXT, "Mixed" TEXT)');
        $this->connection->executeStatement("INSERT INTO \"we.ird\" VALUES ('red', 'Blue')");

        $columns = PersonalColumns::named('weird', 'main.we.ird', ['group', 'Mixed']);
        $before = PersonalValues::before($this->connection, $columns);
        self::assertSame([], $before->empty());
        self::assertSame(['main.we.ird.group still holds "red".', 'main.we.ird.Mixed still holds "Blue".'], $before->survivorsAfter($this->connection));

        self::assertSame('main.we.', PersonalColumns::named('weird', 'main.we.', ['group'])->table);
    }

    public function testThePropertiesThatAreNotMappedAreSkippedNotTheOnesAfterThem(): void
    {
        $columns = PersonalColumns::declaredOn($this->entityManager([__DIR__.'/Fixture/Entity']), Lodge::class);

        self::assertSame([['lodge', 'lodge', ['manager']]], array_map(static fn (PersonalColumns $columns): array => [$columns->store, $columns->table, $columns->columns], $columns));
    }

    public function testBooleansAndIntegersAreReadAsText(): void
    {
        $connection = self::createStub(Connection::class);
        $connection->method('getDatabasePlatform')->willReturn(new SQLitePlatform());
        $connection->method('quoteSingleIdentifier')->willReturnCallback(static fn (string $name): string => '"'.$name.'"');
        $connection->method('fetchAllAssociative')->willReturn([['yes' => true, 'no' => false, 'count' => 42, 'ratio' => 1.5, 'nothing' => null]]);

        $before = PersonalValues::before($connection, PersonalColumns::named('flags', 'flag', ['yes', 'no', 'count', 'ratio', 'nothing']));

        self::assertSame(
            ['flag.yes still holds "1".', 'flag.no still holds "0".', 'flag.count still holds "42".', 'flag.ratio still holds "1.5".'],
            $before->survivorsAfter($connection),
        );
    }

    private function members(string $subject = 'ada'): PersonalColumns
    {
        return PersonalColumns::named('members', 'member', ['email', 'name'], ['subject' => $subject]);
    }

    private function report(ErasureEffect $effect): ErasureReport
    {
        return ErasureReport::of('members', ['members' => $effect]);
    }

    /**
     * @param list<string> $paths
     */
    private function entityManager(array $paths): EntityManager
    {
        $config = new Configuration();
        $config->setMetadataDriverImpl(new AttributeDriver($paths));
        $config->enableNativeLazyObjects(true);

        return new EntityManager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true], $config), $config);
    }
}
