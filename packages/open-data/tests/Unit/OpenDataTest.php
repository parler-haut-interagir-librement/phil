<?php

declare(strict_types=1);

namespace Phil\OpenData\Tests\Unit;

use ArrayIterator;
use DateTimeImmutable;
use Phil\OpenData\AnonymizationStatus;
use Phil\OpenData\Contract\VersionStore;
use Phil\OpenData\Dataset;
use Phil\OpenData\EarlierCounts;
use Phil\OpenData\Exception\InvalidOpenData;
use Phil\OpenData\Exception\PublicationRefused;
use Phil\OpenData\Field;
use Phil\OpenData\FieldType;
use Phil\OpenData\InMemoryAnonymizationStatuses;
use Phil\OpenData\InMemoryVersionStore;
use Phil\OpenData\Licence;
use Phil\OpenData\OpenData;
use Phil\OpenData\PublishedDataset;
use Phil\OpenData\Version;
use Phil\OpenData\Withdrawal;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(OpenData::class)]
#[CoversClass(Version::class)]
#[CoversClass(Withdrawal::class)]
#[CoversClass(PublishedDataset::class)]
#[CoversClass(InMemoryVersionStore::class)]
#[CoversClass(InMemoryAnonymizationStatuses::class)]
#[CoversClass(PublicationRefused::class)]
#[CoversClass(EarlierCounts::class)]
final class OpenDataTest extends TestCase
{
    private InMemoryVersionStore $store;

    private InMemoryAnonymizationStatuses $statuses;

    private DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->store = new InMemoryVersionStore();
        $this->statuses = new InMemoryAnonymizationStatuses();
        $this->now = new DateTimeImmutable('2026-12-16T10:00:00-05:00');
    }

    public function testItPublishesADatedVersionOfANonPersonalDataset(): void
    {
        $openData = $this->openData();
        $version = $openData->publish('budget', '2026-12-16', [['item' => 'Roads', 'amount' => 1200.5], ['amount' => '30', 'item' => '=cmd']], $this->now);
        $csv = "item,amount\r\nRoads,1200.5\r\n'=cmd,30\r\n";

        self::assertSame('budget', $version->datasetId);
        self::assertSame('2026-12-16', $version->day);
        self::assertSame($this->now, $version->publishedAt);
        self::assertSame($csv, $version->csv);
        self::assertSame(hash('sha256', $csv), $version->sha256);
        self::assertSame(\strlen($csv), $version->bytes);
        self::assertSame(2, $version->rows);
        self::assertSame(0, $version->suppressed);
        self::assertFalse($version->isWithdrawn());
        self::assertNull($version->withdrawalReason);
        self::assertSame([$version], $openData->history('budget'));
        self::assertSame($version, $openData->version('budget', '2026-12-16'));
        self::assertNull($openData->version('budget', '2026-12-15'));
    }

    public function testItReadsRowsFromAnIterator(): void
    {
        $version = $this->openData()->publish('budget', '2026-12-16', new ArrayIterator([['item' => 'Roads', 'amount' => 3]]), $this->now);

        self::assertSame(1, $version->rows);
    }

    public function testItRefusesAnUnknownDataset(): void
    {
        $this->expectException(PublicationRefused::class);
        $this->expectExceptionMessageIs('The publication is refused: no dataset has the id "nothing".');

        $this->openData()->publish('nothing', '2026-12-16', [], $this->now);
    }

    public function testItRefusesTwoDatasetsWithOneId(): void
    {
        $this->expectException(InvalidOpenData::class);
        $this->expectExceptionMessageIs('The open data is invalid: two datasets share the id "budget".');

        new OpenData([$this->budget(), $this->budget()], $this->store, $this->statuses);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedDays(): iterable
    {
        yield 'impossible' => ['2026-02-30'];
        yield 'with a time' => ['2026-12-16T00:00'];
        yield 'empty' => [''];
        yield 'NUL byte' => ["2026-12-16\x00"];
    }

    #[DataProvider('refusedDays')]
    public function testItRefusesADayThatIsNotADate(string $day): void
    {
        $this->expectException(InvalidOpenData::class);
        $this->expectExceptionMessageIs('The open data is invalid: the day of a version is a date in the form YYYY-MM-DD.');

        $this->openData()->publish('budget', $day, [], $this->now);
    }

    public function testItRefusesADayToCome(): void
    {
        $this->expectException(PublicationRefused::class);
        $this->expectExceptionMessageIs('The publication is refused: the day 2026-12-17 is still to come.');

        $this->openData()->publish('budget', '2026-12-17', [], $this->now);
    }

    public function testItNeverRewritesAVersion(): void
    {
        $openData = $this->openData();
        $openData->publish('budget', '2026-12-15', [], $this->now);

        $this->expectException(PublicationRefused::class);
        $this->expectExceptionMessageIs('The publication is refused: the dataset "budget" has a version of 2026-12-15, and a version is never rewritten.');

        $openData->publish('budget', '2026-12-15', [], $this->now);
    }

    public function testItRefusesADayBeforeTheLatestVersion(): void
    {
        $openData = $this->openData();
        $openData->publish('budget', '2026-12-15', [], $this->now);

        $this->expectException(PublicationRefused::class);

        $openData->publish('budget', '2026-12-14', [], $this->now);
    }

    public function testALaterDayIsANewVersion(): void
    {
        $openData = $this->openData();
        $first = $openData->publish('budget', '2026-12-15', [], $this->now);
        $second = $openData->publish('budget', '2026-12-16', [['item' => 'Parks', 'amount' => 2]], $this->now);

        self::assertSame([$second, $first], $openData->history('budget'));
        self::assertEquals([new PublishedDataset($this->budget(), $second, '2026-12-15')], $openData->published());
    }

    /**
     * @return iterable<string, array{list<array<string, mixed>>}>
     */
    public static function rowsWithTheWrongFields(): iterable
    {
        yield 'missing' => [[['item' => 'Roads']]];
        yield 'added' => [[['item' => 'Roads', 'amount' => 1, 'secret' => 'x']]];
        yield 'renamed' => [[['item' => 'Roads', 'amounts' => 1]]];
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    #[DataProvider('rowsWithTheWrongFields')]
    public function testARowGivesExactlyTheFields(array $rows): void
    {
        $this->expectException(InvalidOpenData::class);
        $this->expectExceptionMessageIs('The open data is invalid: row 1 of "budget" gives exactly the fields item, amount.');

        $this->openData()->publish('budget', '2026-12-16', $rows, $this->now);
    }

    public function testTheRowOfAWrongFieldIsCounted(): void
    {
        $this->expectException(InvalidOpenData::class);
        $this->expectExceptionMessageIs('The open data is invalid: row 2 of "budget" gives exactly the fields item, amount.');

        $this->openData()->publish('budget', '2026-12-16', [['item' => 'Roads', 'amount' => 1], ['item' => 'Parks']], $this->now);
    }

    public function testACellIsCheckedByItsField(): void
    {
        $this->expectException(InvalidOpenData::class);
        $this->expectExceptionMessageIs('The open data is invalid: the field "amount" holds a finite number.');

        $this->openData()->publish('budget', '2026-12-16', [['item' => 'Roads', 'amount' => 'many']], $this->now);
    }

    public function testNothingIsStoredWhenARowIsRefused(): void
    {
        $openData = $this->openData();

        try {
            $openData->publish('budget', '2026-12-16', [['item' => 'Roads', 'amount' => 1], ['item' => 'Parks', 'amount' => 'x']], $this->now);
        } catch (InvalidOpenData) {
        }

        self::assertSame([], $openData->history('budget'));
        self::assertSame([], $openData->published());
    }

    public function testAnAggregateIsPublishedWithItsSmallCountsSuppressed(): void
    {
        $this->statuses->set('anon-7', AnonymizationStatus::Anonymised);
        $version = $this->openData()->publish('members', '2026-12-16', [
            ['region' => 'East', 'members' => 2],
            ['region' => 'West', 'members' => 40],
            ['region' => 'North', 'members' => 12],
            ['region' => 'South', 'members' => '0'],
        ], $this->now);

        self::assertSame("region,members\r\nEast,\r\nWest,40\r\nNorth,\r\nSouth,0\r\n", $version->csv);
        self::assertSame(2, $version->suppressed);
        self::assertSame(4, $version->rows);
    }

    public function testAnAggregateUsesItsOwnThreshold(): void
    {
        $this->statuses->set('anon-7', AnonymizationStatus::Anonymised);
        $version = $this->openData()->publish('members', '2026-12-16', [['region' => 'East', 'members' => 5], ['region' => 'West', 'members' => 9], ['region' => 'North', 'members' => 10]], $this->now);

        self::assertSame("region,members\r\nEast,\r\nWest,\r\nNorth,10\r\n", $version->csv);
    }

    /**
     * @return iterable<string, array{AnonymizationStatus, string}>
     */
    public static function unestablishedAnonymizations(): iterable
    {
        yield 'reassessment due' => [AnonymizationStatus::ReassessmentDue, 'reassessment due'];
        yield 'not anonymised' => [AnonymizationStatus::NotAnonymised, 'not anonymised'];
    }

    #[DataProvider('unestablishedAnonymizations')]
    public function testAnAggregateWaitsForItsAnonymization(AnonymizationStatus $status, string $said): void
    {
        $this->statuses->set('anon-7', $status);

        $this->expectException(PublicationRefused::class);
        $this->expectExceptionMessageIs(\sprintf('The publication is refused: the aggregate "members" is drawn from personal information, and its line "anon-7" of the register of anonymizations is %s.', $said));

        $this->openData()->publish('members', '2026-12-16', [], $this->now);
    }

    public function testAnAggregateWithoutALineInTheRegisterIsRefused(): void
    {
        $this->expectException(PublicationRefused::class);
        $this->expectExceptionMessageIs('The publication is refused: the aggregate "members" is drawn from personal information, and its line "anon-7" of the register of anonymizations is unknown.');

        $this->openData()->publish('members', '2026-12-16', [], $this->now);
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function refusedCounts(): iterable
    {
        yield 'missing' => [null];
        yield 'negative' => [-1];
    }

    #[DataProvider('refusedCounts')]
    public function testAnAggregateCountsZeroOrMore(mixed $count): void
    {
        $this->statuses->set('anon-7', AnonymizationStatus::Anonymised);

        $this->expectException(InvalidOpenData::class);
        $this->expectExceptionMessageIs('The open data is invalid: row 2 of "members" gives a count of zero or more.');

        $this->openData()->publish('members', '2026-12-16', [['region' => 'East', 'members' => 10], ['region' => 'West', 'members' => $count]], $this->now);
    }

    public function testAnAggregateHasOneRowPerCombination(): void
    {
        $this->statuses->set('anon-7', AnonymizationStatus::Anonymised);

        $this->expectException(InvalidOpenData::class);
        $this->expectExceptionMessageIs('The open data is invalid: row 3 of "members" repeats the dimensions of row 1.');

        $this->openData()->publish('members', '2026-12-16', [['region' => 'East', 'members' => 10], ['region' => 'West', 'members' => 10], ['region' => 'East', 'members' => 20]], $this->now);
    }

    public function testAnAggregateWithoutDimensionsHasOneRow(): void
    {
        $this->statuses->set('anon-7', AnonymizationStatus::Anonymised);
        $total = Dataset::aggregate('total', 'Total', 'All members.', Licence::Cc0, 'The club', [], new Field('members', FieldType::Integer, 'Members'), 'anon-7');
        $openData = new OpenData([$total], $this->store, $this->statuses);

        self::assertSame("members\r\n6\r\n", $openData->publish('total', '2026-12-15', [['members' => 6]], $this->now)->csv);
        self::assertSame("members\r\n\r\n", $openData->publish('total', '2026-12-16', [['members' => 3]], $this->now)->csv);

        $this->expectException(InvalidOpenData::class);
        $this->expectExceptionMessageIs('The open data is invalid: row 2 of "total" repeats the dimensions of row 1.');

        $openData->publish('total', '2026-12-17', [['members' => 30], ['members' => 40]], $this->now->modify('+1 day'));
    }

    public function testReviewWithdrawsAnAggregateWhoseAnonymizationFailed(): void
    {
        $openData = $this->openData();
        $this->statuses->set('anon-7', AnonymizationStatus::Anonymised);
        $openData->publish('members', '2026-12-14', [['region' => 'East', 'members' => 10]], $this->now);
        $openData->publish('members', '2026-12-15', [['region' => 'East', 'members' => 11]], $this->now);
        $openData->publish('budget', '2026-12-15', [], $this->now);

        self::assertSame([], $openData->review($this->now));

        $this->statuses->set('anon-7', AnonymizationStatus::NotAnonymised);
        $later = $this->now->modify('+1 day');
        $withdrawals = $openData->review($later);

        self::assertEquals([new Withdrawal('members', 'Its anonymization is not anonymised in the register of anonymizations.', 2, AnonymizationStatus::NotAnonymised)], $withdrawals);

        foreach ($openData->history('members') as $version) {
            self::assertTrue($version->isWithdrawn());
            self::assertNull($version->csv);
            self::assertSame($later, $version->withdrawnAt);
            self::assertSame('Its anonymization is not anonymised in the register of anonymizations.', $version->withdrawalReason);
            self::assertSame(1, $version->rows);
            self::assertSame(hash('sha256', ['2026-12-14' => "region,members\r\nEast,10\r\n", '2026-12-15' => "region,members\r\nEast,11\r\n"][$version->day]), $version->sha256);
        }

        self::assertSame(['budget'], array_map(static fn (PublishedDataset $entry): string => $entry->dataset->id, $openData->published()));
        self::assertSame([], $openData->review($later), 'A dataset already withdrawn is not withdrawn again.');
        self::assertFalse($openData->history('budget')[0]->isWithdrawn());
    }

    public function testReviewGoesThroughEveryAggregate(): void
    {
        $aggregates = array_map(
            static fn (string $id): Dataset => Dataset::aggregate($id, 'Members', 'Members.', Licence::Cc0, 'Club', [], new Field('members', FieldType::Integer, 'Members'), 'anon-'.$id),
            ['first', 'second', 'third'],
        );
        $openData = new OpenData($aggregates, $this->store, $this->statuses);

        foreach (['first', 'second', 'third'] as $id) {
            $this->statuses->set('anon-'.$id, AnonymizationStatus::Anonymised);
            $openData->publish($id, '2026-12-15', [], $this->now);
        }

        $this->statuses->set('anon-second', AnonymizationStatus::NotAnonymised);
        $this->statuses->set('anon-third', AnonymizationStatus::NotAnonymised);

        self::assertSame(['second', 'third'], array_map(static fn (Withdrawal $withdrawal): string => $withdrawal->datasetId, $openData->review($this->now)));
    }

    public function testReviewWithdrawsAnUnknownLine(): void
    {
        $openData = $this->openData();
        $this->statuses->set('anon-7', AnonymizationStatus::Anonymised);
        $openData->publish('members', '2026-12-15', [], $this->now);
        $this->statuses->set('anon-7', AnonymizationStatus::Unknown);

        self::assertSame(AnonymizationStatus::Unknown, $openData->review($this->now)[0]->status);
    }

    public function testReviewWithdrawsAnOverdueReassessmentByDefault(): void
    {
        $openData = $this->openData();
        $this->statuses->set('anon-7', AnonymizationStatus::Anonymised);
        $openData->publish('members', '2026-12-15', [], $this->now);
        $this->statuses->set('anon-7', AnonymizationStatus::ReassessmentDue);

        $withdrawals = $openData->review($this->now);

        self::assertCount(1, $withdrawals);
        self::assertSame('Its anonymization is reassessment due in the register of anonymizations.', $withdrawals[0]->reason);
    }

    public function testReviewMayLeaveAnOverdueReassessmentPublished(): void
    {
        $openData = new OpenData([$this->members()], $this->store, $this->statuses, withdrawWhenOverdue: false);
        $this->statuses->set('anon-7', AnonymizationStatus::Anonymised);
        $openData->publish('members', '2026-12-15', [], $this->now);
        $this->statuses->set('anon-7', AnonymizationStatus::ReassessmentDue);

        self::assertSame([], $openData->review($this->now));

        $this->statuses->set('anon-7', AnonymizationStatus::NotAnonymised);

        self::assertCount(1, $openData->review($this->now->modify('+1 day')));
    }

    public function testAWithdrawnAggregateIsPublishedAgainOnceAnonymizedAgain(): void
    {
        $openData = $this->openData();
        $this->statuses->set('anon-7', AnonymizationStatus::Anonymised);
        $openData->publish('members', '2026-12-14', [], $this->now);
        $openData->withdraw('members', $this->now, 'Reassessment failed.');

        $again = $openData->publish('members', '2026-12-16', [], $this->now);

        self::assertEquals([new PublishedDataset($this->members(), $again, '2026-12-16')], $openData->published());
        self::assertTrue($openData->version('members', '2026-12-14')?->isWithdrawn());
    }

    public function testWithdrawCountsOnlyTheVersionsStillPublished(): void
    {
        $openData = $this->openData();
        $openData->publish('budget', '2026-12-14', [], $this->now);

        $first = $openData->withdraw('budget', $this->now, 'Published by mistake.');
        $openData->publish('budget', '2026-12-15', [], $this->now);
        $second = $openData->withdraw('budget', $this->now, 'Again.');

        self::assertEquals(new Withdrawal('budget', 'Published by mistake.', 1), $first);
        self::assertSame(1, $second->versions);
        self::assertNull($second->status);
        self::assertSame('Published by mistake.', $openData->version('budget', '2026-12-14')?->withdrawalReason);
    }

    public function testWithdrawRefusesAnUnknownDataset(): void
    {
        $this->expectException(PublicationRefused::class);

        $this->openData()->withdraw('nothing', $this->now, 'Reason.');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedReasons(): iterable
    {
        yield 'empty' => [''];
        yield 'padded' => [' Reason'];
        yield 'line break' => ["Rea\nson"];
        yield 'too long' => [str_repeat('a', 501)];
    }

    #[DataProvider('refusedReasons')]
    public function testWithdrawGivesAReason(string $reason): void
    {
        $this->expectException(InvalidOpenData::class);
        $this->expectExceptionMessageIs('The open data is invalid: the reason of a withdrawal holds 1 to 500 printable characters, without spaces around them.');

        $this->openData()->withdraw('budget', $this->now, $reason);
    }

    public function testTheLongestReasonIsKept(): void
    {
        self::assertSame(500, mb_strlen($this->openData()->withdraw('budget', $this->now, str_repeat('é', 500))->reason));
    }

    public function testDatasetGivesTheDeclaredDataset(): void
    {
        self::assertEquals($this->budget(), $this->openData()->dataset('budget'));
    }

    public function testThePublishedDatasetsFollowTheirDeclaration(): void
    {
        $openData = $this->openData();
        $this->statuses->set('anon-7', AnonymizationStatus::Anonymised);
        $openData->publish('members', '2026-12-16', [], $this->now);
        $openData->publish('budget', '2026-12-16', [], $this->now);

        self::assertSame(['budget', 'members'], array_map(static fn (PublishedDataset $entry): string => $entry->dataset->id, $openData->published()));
    }

    public function testAVersionIsComparedWithThoseStillPublished(): void
    {
        $openData = $this->openData();
        $this->statuses->set('anon-7', AnonymizationStatus::Anonymised);
        $rows = static fn (int $formula, int $east, int $west): array => [['region' => '=A', 'members' => $formula], ['region' => 'East', 'members' => $east], ['region' => 'West', 'members' => $west]];

        self::assertSame("region,members\r\n'=A,30\r\nEast,\r\nWest,\r\n", $openData->publish('members', '2026-12-14', $rows(30, 2, 20), $this->now)->csv);
        self::assertSame("region,members\r\n'=A,19\r\nEast,\r\nWest,\r\n", $openData->publish('members', '2026-12-15', $rows(19, 2, 20), $this->now)->csv);

        $this->store = new InMemoryVersionStore();
        $openData = $this->openData();
        $openData->publish('members', '2026-12-14', $rows(30, 12, 20), $this->now);

        try {
            $openData->publish('members', '2026-12-15', $rows(30, 2, 20), $this->now);
            self::fail('A count the earlier file gives away was published.');
        } catch (PublicationRefused $publicationRefused) {
            self::assertStringContainsString('the one of 2026-12-14, still published', $publicationRefused->getMessage());
        }

        self::assertCount(1, $openData->history('members'));
        $openData->withdraw('members', $this->now, 'Compared with the next one, it gives a count away.');
        self::assertSame("region,members\r\n'=A,30\r\nEast,\r\nWest,\r\n", $openData->publish('members', '2026-12-15', $rows(30, 2, 20), $this->now)->csv);
    }

    public function testAVersionIsComparedWithEachOfThoseStillPublished(): void
    {
        $openData = $this->openData();
        $this->statuses->set('anon-7', AnonymizationStatus::Anonymised);
        $rows = static fn (int $east, int $west): array => [['region' => 'East', 'members' => $east], ['region' => 'West', 'members' => $west]];
        $openData->publish('members', '2026-12-13', $rows(12, 20), $this->now);
        $openData->publish('members', '2026-12-14', $rows(12, 30), $this->now);

        $this->expectException(PublicationRefused::class);
        $this->expectExceptionMessageIsOrContains('the one of 2026-12-13, still published');

        $openData->publish('members', '2026-12-15', $rows(2, 20), $this->now);
    }

    public function testARaisedThresholdWithdrawsEveryVersionThatShowsACountNowTooSmall(): void
    {
        $rows = static fn (int $east, int $west, int $north): array => [['region' => 'East', 'members' => $east], ['region' => 'West', 'members' => $west], ['region' => 'North', 'members' => $north]];
        $before = $this->raisedFrom(5);
        $before->publish('members', '2026-12-11', $rows(7, 20, 30), $this->now);

        $unrelated = $before->publish('members', '2026-12-12', $rows(12, 21, 31), $this->now);
        $before->publish('members', '2026-12-13', $rows(7, 22, 32), $this->now);
        $before->publish('budget', '2026-12-13', [], $this->now);

        $openData = $this->openData();
        $later = $this->now->modify('+1 hour');
        $version = $openData->publish('members', '2026-12-16', $rows(7, 23, 33), $later);

        self::assertSame("region,members\r\nEast,\r\nWest,\r\nNorth,33\r\n", $version->csv);
        self::assertSame(['2026-12-13', '2026-12-11'], $version->withdrew);
        self::assertSame($version, $openData->version('members', '2026-12-16'));
        self::assertSame($unrelated, $openData->version('members', '2026-12-12'));
        self::assertSame([], $unrelated->withdrew);
        self::assertFalse($openData->history('budget')[0]->isWithdrawn());

        foreach ($version->withdrew as $day) {
            $withdrawn = $openData->version('members', $day);
            self::assertInstanceOf(Version::class, $withdrawn);
            self::assertTrue($withdrawn->isWithdrawn());
            self::assertNull($withdrawn->csv);
            self::assertSame($later, $withdrawn->withdrawnAt);
            self::assertSame('It shows a count under 10, the threshold of the version of 2026-12-16.', $withdrawn->withdrawalReason);
        }

        self::assertEquals(new PublishedDataset($this->members(), $version, '2026-12-12'), $openData->published()[1]);
        self::assertSame(['2026-12-13', '2026-12-11'], $version->withdrawn($later, 'Later.')->withdrew, 'The history keeps what a version withdrew once it is withdrawn too.');
    }

    public function testTheVersionAndItsWithdrawalsReachTheStoreInOneCall(): void
    {
        $before = $this->raisedFrom(5);
        $before->publish('members', '2026-12-13', [['region' => 'East', 'members' => 7]], $this->now);
        $before->publish('members', '2026-12-14', [['region' => 'East', 'members' => 12]], $this->now);

        $store = $this->createMock(VersionStore::class);
        $store->method('versions')->willReturn($this->store->versions('members'));
        $store->expects($this->never())->method('replace');
        $store->expects($this->once())->method('add')->with(
            self::callback(static fn (Version $version): bool => '2026-12-15' === $version->day),
            self::callback(static fn (array $withdrawn): bool => array_is_list($withdrawn) && 1 === \count($withdrawn) && $withdrawn[0] instanceof Version && '2026-12-13' === $withdrawn[0]->day && $withdrawn[0]->isWithdrawn()),
        );

        new OpenData([$this->members()], $store, $this->statuses)->publish('members', '2026-12-15', [['region' => 'East', 'members' => 7]], $this->now);
    }

    /**
     * @return iterable<string, array{int, int, list<string>}>
     */
    public static function countsBesideARaisedThreshold(): iterable
    {
        yield 'just under it' => [9, 9, ['2026-12-14']];
        yield 'at it' => [10, 10, []];
        yield 'a zero' => [0, 0, []];
        yield 'another count in the earlier version' => [8, 9, []];
    }

    /**
     * @param list<string> $withdrew
     */
    #[DataProvider('countsBesideARaisedThreshold')]
    public function testOnlyTheCountThatIsNowTooSmallWithdrawsAVersion(int $earlier, int $count, array $withdrew): void
    {
        $this->raisedFrom(5)->publish('members', '2026-12-14', [['region' => 'East', 'members' => $earlier]], $this->now);

        self::assertSame($withdrew, $this->openData()->publish('members', '2026-12-15', [['region' => 'East', 'members' => $count]], $this->now)->withdrew);
    }

    public function testNothingIsWithdrawnWhenTheVersionIsRefusedForAnotherOne(): void
    {
        $rows = static fn (int $east): array => [['region' => 'East', 'members' => $east], ['region' => 'West', 'members' => 20]];
        $before = $this->raisedFrom(5);
        $before->publish('members', '2026-12-13', $rows(12), $this->now);
        $before->publish('members', '2026-12-14', $rows(7), $this->now);

        $history = $before->history('members');

        try {
            $this->openData()->publish('members', '2026-12-15', $rows(7), $this->now);
            self::fail('A count the file of 2026-12-13 gives away was published.');
        } catch (PublicationRefused $publicationRefused) {
            self::assertStringContainsString('the one of 2026-12-13, still published', $publicationRefused->getMessage());
        }

        self::assertSame($history, $this->openData()->history('members'));
    }

    public function testAZeroSuppressedForWantOfAnotherCountIsPublishedBesideTheVersionThatShowsIt(): void
    {
        $openData = $this->openData();
        $this->statuses->set('anon-7', AnonymizationStatus::Anonymised);
        $rows = static fn (int $east): array => [['region' => 'East', 'members' => $east], ['region' => 'West', 'members' => 0]];
        $openData->publish('members', '2026-12-14', $rows(12), $this->now);
        $version = $openData->publish('members', '2026-12-15', $rows(2), $this->now);

        self::assertSame("region,members\r\nEast,\r\nWest,\r\n", $version->csv);
        self::assertSame([], $version->withdrew);
        self::assertFalse($openData->version('members', '2026-12-14')?->isWithdrawn());
    }

    public function testAVersionOfOtherColumnsIsNotCompared(): void
    {
        $this->statuses->set('anon-7', AnonymizationStatus::Anonymised);
        $this->openData()->publish('members', '2026-12-14', [['region' => 'East', 'members' => 12], ['region' => 'West', 'members' => 20]], $this->now);
        $renamed = Dataset::aggregate('members', 'Members', 'Members by city.', Licence::Cc0, 'The club', [new Field('city', FieldType::String, 'City')], new Field('members', FieldType::Integer, 'Members'), 'anon-7', 10);

        self::assertSame("city,members\r\nEast,\r\nWest,\r\n", new OpenData([$renamed], $this->store, $this->statuses)->publish('members', '2026-12-15', [['city' => 'East', 'members' => 2], ['city' => 'West', 'members' => 20]], $this->now)->csv);
    }

    private function openData(): OpenData
    {
        return new OpenData([$this->budget(), $this->members()], $this->store, $this->statuses);
    }

    /**
     * The same datasets when the threshold of the members, 10 today, was still lower.
     */
    private function raisedFrom(int $threshold): OpenData
    {
        $this->statuses->set('anon-7', AnonymizationStatus::Anonymised);

        return new OpenData([$this->budget(), $this->members($threshold)], $this->store, $this->statuses);
    }

    private function budget(): Dataset
    {
        return Dataset::nonPersonal('budget', 'Budget', 'The budget.', Licence::CcBy, 'City', [new Field('item', FieldType::String, 'Item'), new Field('amount', FieldType::Number, 'Amount')]);
    }

    private function members(int $threshold = 10): Dataset
    {
        return Dataset::aggregate('members', 'Members', 'Members by region.', Licence::Cc0, 'The club', [new Field('region', FieldType::String, 'Region')], new Field('members', FieldType::Integer, 'Members'), 'anon-7', $threshold);
    }
}
