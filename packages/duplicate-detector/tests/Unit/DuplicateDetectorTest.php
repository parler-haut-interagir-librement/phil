<?php

declare(strict_types=1);

namespace Phil\DuplicateDetector\Tests\Unit;

use Phil\DuplicateDetector\Blocking\BlockingKeyInterface;
use Phil\DuplicateDetector\Blocking\FieldPrefix;
use Phil\DuplicateDetector\Blocking\FieldValue;
use Phil\DuplicateDetector\Comparison;
use Phil\DuplicateDetector\DuplicateDetector;
use Phil\DuplicateDetector\Exception\InvalidConfiguration;
use Phil\DuplicateDetector\Exception\InvalidRecord;
use Phil\DuplicateDetector\Exception\LimitReached;
use Phil\DuplicateDetector\FieldOutcome;
use Phil\DuplicateDetector\FieldScore;
use Phil\DuplicateDetector\InMemoryDismissedPairs;
use Phil\DuplicateDetector\Level;
use Phil\DuplicateDetector\Limits;
use Phil\DuplicateDetector\Normalizer\Casefold;
use Phil\DuplicateDetector\Record;
use Phil\DuplicateDetector\Rule;
use Phil\DuplicateDetector\Similarity\Exact;
use Phil\DuplicateDetector\Similarity\JaroWinkler;
use Phil\DuplicateDetector\Thresholds;
use Phil\DuplicateDetector\Verdict;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DuplicateDetector::class)]
#[CoversClass(InvalidConfiguration::class)]
#[CoversClass(InvalidRecord::class)]
#[UsesClass(Comparison::class)]
#[UsesClass(FieldScore::class)]
#[UsesClass(Rule::class)]
#[UsesClass(Level::class)]
#[UsesClass(Record::class)]
#[UsesClass(Thresholds::class)]
#[UsesClass(Limits::class)]
#[UsesClass(LimitReached::class)]
#[UsesClass(InMemoryDismissedPairs::class)]
#[UsesClass(FieldValue::class)]
#[UsesClass(FieldPrefix::class)]
#[UsesClass(Exact::class)]
#[UsesClass(JaroWinkler::class)]
#[UsesClass(Casefold::class)]
final class DuplicateDetectorTest extends TestCase
{
    public function testAllFieldsAgreeingMakeADuplicate(): void
    {
        $comparison = $this->detector()->compare($this->person('a', 'Marie', 'm@example.org', 'Paris'), $this->person('b', 'MARIE ', 'M@example.org', 'paris'));

        self::assertSame('a', $comparison->left);
        self::assertSame('b', $comparison->right);
        self::assertEqualsWithDelta(9.0, $comparison->score, 1e-9);
        self::assertSame(Verdict::Duplicate, $comparison->verdict);
        self::assertSame(['name', 'email', 'city'], array_map(static fn (FieldScore $field): string => $field->field, $comparison->fields));
        self::assertSame(FieldOutcome::Compared, $comparison->fields[0]->outcome);
        self::assertSame(1.0, $comparison->fields[0]->similarity);
        self::assertSame(0, $comparison->fields[0]->level);
        self::assertEqualsWithDelta(3.0, $comparison->fields[0]->weight, 1e-9);
    }

    public function testOneFieldAgainstMakesAPairToReview(): void
    {
        $comparison = $this->detector()->compare($this->person('a', 'Marie', 'm@example.org', 'Paris'), $this->person('b', 'Marie', 'm@example.org', 'Lyon'));

        self::assertEqualsWithDelta(3.0, $comparison->score, 1e-9);
        self::assertSame(Verdict::Review, $comparison->verdict);
        self::assertSame(['city'], array_map(static fn (FieldScore $field): string => $field->field, $comparison->contradictions()));
        self::assertSame(0.0, $comparison->fields[2]->similarity);
        self::assertSame(1, $comparison->fields[2]->level);
        self::assertEqualsWithDelta(-3.0, $comparison->fields[2]->weight, 1e-9);
    }

    public function testAMissingFieldWeighsNothing(): void
    {
        $comparison = $this->detector()->compare($this->person('a', 'Marie', null, 'Paris'), $this->person('b', 'Marie', 'm@example.org', '  '));

        self::assertEqualsWithDelta(3.0, $comparison->score, 1e-9);
        self::assertSame(FieldOutcome::Missing, $comparison->fields[1]->outcome);
        self::assertSame(FieldOutcome::Missing, $comparison->fields[2]->outcome);
        self::assertSame(0.0, $comparison->fields[2]->weight);
        self::assertNull($comparison->fields[2]->similarity);
    }

    public function testMostlyDisagreeingIsDistinct(): void
    {
        $comparison = $this->detector()->compare($this->person('a', 'Marie', 'x@example.org', 'Paris'), $this->person('b', 'Marie', 'm@example.org', 'Lyon'));

        self::assertEqualsWithDelta(-3.0, $comparison->score, 1e-9);
        self::assertSame(Verdict::Distinct, $comparison->verdict);
    }

    public function testASensitiveFieldIsReadOnlyWhenAllowed(): void
    {
        $detector = new DuplicateDetector([$this->rule('name'), $this->rule('birth', sensitive: true)], new Thresholds(6.0, 3.0));
        $left = new Record('a', ['name' => 'Marie', 'birth' => '1867-11-07']);
        $right = new Record('b', ['name' => 'Marie', 'birth' => '1867-11-07']);

        $hidden = $detector->compare($left, $right);
        self::assertSame(FieldOutcome::Sensitive, $hidden->fields[1]->outcome);
        self::assertNull($hidden->fields[1]->similarity);
        self::assertEqualsWithDelta(3.0, $hidden->score, 1e-9);

        $allowed = $detector->compare($left, $right, true);
        self::assertSame(FieldOutcome::Compared, $allowed->fields[1]->outcome);
        self::assertEqualsWithDelta(6.0, $allowed->score, 1e-9);
        self::assertSame(Verdict::Duplicate, $allowed->verdict);
    }

    public function testAPartialLevelWeighsItsOwnWeight(): void
    {
        $rule = new Rule('name', new JaroWinkler(), [new Level(0.95, 0.8, 0.1), new Level(0.8, 0.4, 0.1), new Level(0.0, 0.1, 0.8)]);
        $comparison = new DuplicateDetector([$rule])->compare(new Record('a', ['name' => 'DWAYNE']), new Record('b', ['name' => 'DUANE']));

        self::assertEqualsWithDelta(0.84, (float) $comparison->fields[0]->similarity, 1e-9);
        self::assertSame(1, $comparison->fields[0]->level);
        self::assertEqualsWithDelta(2.0, $comparison->score, 1e-9);
    }

    public function testARecordIsNotComparedWithItself(): void
    {
        $this->expectException(InvalidRecord::class);
        $this->expectExceptionMessageIsOrContains('The record "a" is not compared with itself.');

        $this->detector()->compare(new Record('a', []), new Record('a', []));
    }

    public function testAValueLongerThanTheBoundIsRefusedOnEitherSide(): void
    {
        $detector = new DuplicateDetector([$this->rule('name')], limits: new Limits(valueLength: 5));
        $five = new Record('a', ['name' => 'ééééé', 'other' => 'longer than five']);

        self::assertSame(Verdict::Distinct, $detector->compare($five, new Record('b', ['name' => 'abcde']))->verdict);

        try {
            $detector->compare($five, new Record('b', ['name' => 'abcdef']));
            self::fail('A value of six characters was compared.');
        } catch (InvalidRecord $invalidRecord) {
            self::assertSame('The field "name" of the record "b" is longer than 5 characters.', $invalidRecord->getMessage());
        }

        $this->expectException(InvalidRecord::class);
        $this->expectExceptionMessageIsOrContains('The field "name" of the record "c" is longer than 5 characters.');

        $detector->compare(new Record('c', ['name' => 'abcdef']), $five);
    }

    public function testRulesAreBetweenOneAndSixtyFour(): void
    {
        $rules = [];

        for ($index = 0; $index < 64; ++$index) {
            $rules[] = $this->rule('f'.$index);
        }

        self::assertCount(64, new DuplicateDetector($rules)->compare(new Record('a', []), new Record('b', []))->fields);

        try {
            new DuplicateDetector([]);
            self::fail('A detector without rules was built.');
        } catch (InvalidConfiguration $invalidConfiguration) {
            self::assertSame('A detector has 1 to 64 rules; got 0.', $invalidConfiguration->getMessage());
        }

        $this->expectException(InvalidConfiguration::class);
        $this->expectExceptionMessageIsOrContains('A detector has 1 to 64 rules; got 65.');

        new DuplicateDetector([...$rules, $this->rule('f64')]);
    }

    public function testAFieldHasOneRule(): void
    {
        $this->expectException(InvalidConfiguration::class);
        $this->expectExceptionMessageIsOrContains('The field "name" has two rules.');

        new DuplicateDetector([$this->rule('name'), $this->rule('city'), $this->rule('name')]);
    }

    public function testTheCandidatesOfARecordComeTheHighestFirst(): void
    {
        $record = $this->person('new', 'Marie', 'm@example.org', 'Paris');
        $found = $this->detector()->candidatesFor($record, [
            $this->person('lyon', 'Marie', 'm@example.org', 'Lyon'),
            $this->person('new', 'Marie', 'm@example.org', 'Paris'),
            $this->person('same', 'Marie', 'm@example.org', 'Paris'),
            $this->person('other', 'Pierre', 'p@example.org', 'Lyon'),
            $this->person('also', 'Marie', 'm@example.org', 'Lyon'),
        ]);

        self::assertSame([['new', 'same', Verdict::Duplicate], ['new', 'also', Verdict::Review], ['new', 'lyon', Verdict::Review]], array_map(static fn (Comparison $comparison): array => [$comparison->left, $comparison->right, $comparison->verdict], $found));
    }

    public function testTheCandidatesLeaveTheDismissedPairsOut(): void
    {
        $dismissed = new InMemoryDismissedPairs();
        $dismissed->dismiss('same', 'new');

        $detector = new DuplicateDetector($this->rules(), new Thresholds(6.0, 3.0), dismissed: $dismissed);

        $found = $detector->candidatesFor($this->person('new', 'Marie', 'm@example.org', 'Paris'), [
            $this->person('same', 'Marie', 'm@example.org', 'Paris'),
            $this->person('twin', 'Marie', 'm@example.org', 'Paris'),
        ]);

        self::assertSame(['twin'], array_map(static fn (Comparison $comparison): string => $comparison->right, $found));
    }

    public function testTheCandidatesReadNoMoreRecordsThanTheBound(): void
    {
        $detector = new DuplicateDetector($this->rules(), limits: new Limits(records: 2));
        $record = $this->person('new', 'Marie', null, null);

        self::assertSame([], $detector->candidatesFor($record, [$this->person('a', 'Pierre', null, null), $this->person('b', 'Paul', null, null)]));

        $this->expectException(LimitReached::class);

        $detector->candidatesFor($record, [$this->person('a', 'Pierre', null, null), $this->person('b', 'Paul', null, null), $this->person('c', 'Jacques', null, null)]);
    }

    public function testAScanComparesTheRecordsOfEachBlockOncePerPair(): void
    {
        $detector = new DuplicateDetector($this->rules(), new Thresholds(6.0, 3.0), [new FieldValue('city', [new Casefold()]), new FieldPrefix('name', 1, [new Casefold()])]);

        $result = $detector->scan([
            $this->person('a', 'Marie', 'm@example.org', 'Paris'),
            $this->person('b', 'Marie', 'm@example.org', 'paris'),
            $this->person('c', 'Pierre', 'p@example.org', 'Lyon'),
            $this->person('d', 'Marie', 'm@example.org', 'Lyon'),
            $this->person('e', 'Zoé', null, null),
        ]);

        // City: a-b, c-d; first letter: a-b again, a-d, b-d.
        self::assertSame(4, $result->compared);
        self::assertTrue($result->isComplete());
        self::assertSame([['a', 'b', 9.0], ['a', 'd', 3.0], ['b', 'd', 3.0]], array_map(static fn (Comparison $comparison): array => [$comparison->left, $comparison->right, round($comparison->score, 6)], $result->comparisons));
    }

    public function testAScanWithoutBlockingKeysPutsEveryRecordInOneBlock(): void
    {
        $detector = new DuplicateDetector($this->rules(), new Thresholds(6.0, 3.0));

        $result = $detector->scan([
            $this->person('a', 'Marie', 'm@example.org', 'Paris'),
            $this->person('b', 'Pierre', 'p@example.org', 'Lyon'),
            $this->person('c', 'Marie', 'm@example.org', 'Paris'),
        ]);

        self::assertSame(3, $result->compared);
        self::assertSame([['a', 'c']], array_map(static fn (Comparison $comparison): array => [$comparison->left, $comparison->right], $result->comparisons));
    }

    public function testAScanLeavesAnOversizedBlockOutAndNamesIt(): void
    {
        $detector = new DuplicateDetector($this->rules(), new Thresholds(6.0, 3.0), [new FieldValue('city')], limits: new Limits(blockSize: 2));

        $result = $detector->scan([
            $this->person('c', 'Marie', 'm@example.org', 'Lyon'),
            $this->person('a', 'Marie', 'm@example.org', 'Paris'),
            $this->person('d', 'Marie', 'm@example.org', 'Lyon'),
            $this->person('b', 'Marie', 'm@example.org', 'Paris'),
            $this->person('e', 'Marie', 'm@example.org', 'Lyon'),
        ]);

        self::assertSame(['0:Lyon' => 3], $result->oversized);
        self::assertSame(1, $result->compared);
        self::assertFalse($result->isComplete());
        self::assertCount(1, $result->duplicates());
    }

    public function testAScanStopsAtTheBoundOnPairs(): void
    {
        $detector = new DuplicateDetector($this->rules(), new Thresholds(6.0, 3.0), limits: new Limits(pairs: 2));

        $result = $detector->scan([
            $this->person('a', 'Marie', 'm@example.org', 'Paris'),
            $this->person('b', 'Pierre', 'p@example.org', 'Lyon'),
            $this->person('c', 'Marie', 'm@example.org', 'Paris'),
        ]);

        self::assertTrue($result->truncated);
        self::assertSame(2, $result->compared);
        self::assertSame([['a', 'c']], array_map(static fn (Comparison $comparison): array => [$comparison->left, $comparison->right], $result->comparisons));
    }

    public function testAScanThatEndsExactlyAtTheBoundIsNotTruncated(): void
    {
        $detector = new DuplicateDetector($this->rules(), limits: new Limits(pairs: 1));

        $result = $detector->scan([$this->person('a', 'Marie', null, null), $this->person('b', 'Pierre', null, null)]);

        self::assertFalse($result->truncated);
        self::assertSame(1, $result->compared);
    }

    public function testAScanSkipsTheDismissedPairsWithoutCountingThem(): void
    {
        $dismissed = new InMemoryDismissedPairs();
        $dismissed->dismiss('a', 'b');

        $detector = new DuplicateDetector($this->rules(), new Thresholds(6.0, 3.0), [new FieldValue('city'), new FieldValue('name')], $dismissed, new Limits(pairs: 1));

        $result = $detector->scan([
            $this->person('a', 'Marie', 'm@example.org', 'Paris'),
            $this->person('b', 'Marie', 'm@example.org', 'Paris'),
            $this->person('c', 'Pierre', 'p@example.org', 'Lyon'),
            $this->person('d', 'Pierre', 'p@example.org', 'Lyon'),
        ]);

        self::assertFalse($result->truncated);
        self::assertSame(1, $result->compared);
        self::assertSame([['c', 'd']], array_map(static fn (Comparison $comparison): array => [$comparison->left, $comparison->right], $result->comparisons));
    }

    public function testAScanGoesOnInTheBlockAfterADismissedPair(): void
    {
        $dismissed = new InMemoryDismissedPairs();
        $dismissed->dismiss('a', 'b');

        $detector = new DuplicateDetector($this->rules(), new Thresholds(6.0, 3.0), dismissed: $dismissed);

        $result = $detector->scan([
            $this->person('a', 'Marie', 'm@example.org', 'Paris'),
            $this->person('b', 'Marie', 'm@example.org', 'Paris'),
            $this->person('c', 'Marie', 'm@example.org', 'Paris'),
        ]);

        self::assertSame(2, $result->compared);
        self::assertSame([['a', 'c'], ['b', 'c']], array_map(static fn (Comparison $comparison): array => [$comparison->left, $comparison->right], $result->comparisons));
    }

    public function testAScanChecksEveryRecordEvenOneAloneInItsBlock(): void
    {
        $detector = new DuplicateDetector($this->rules(), blocking: [new FieldValue('city')], limits: new Limits(valueLength: 5));

        $this->expectException(InvalidRecord::class);
        $this->expectExceptionMessageIsOrContains('The field "name" of the record "b" is longer than 5 characters.');

        $detector->scan([$this->person('a', 'Marie', null, 'Paris'), $this->person('b', 'Marie-Pierre', null, 'Lyon')]);
    }

    public function testAKeyRepeatedByABlockingKeyPutsTheRecordInItsBlockOnce(): void
    {
        $twice = new class implements BlockingKeyInterface {
            public function keys(Record $record): array
            {
                return ['same', 'same'];
            }
        };
        $detector = new DuplicateDetector($this->rules(), new Thresholds(6.0, 3.0), [$twice]);

        $result = $detector->scan([$this->person('a', 'Marie', null, null), $this->person('b', 'Marie', null, null)]);

        self::assertSame(1, $result->compared);
    }

    public function testCandidatesAndScansLeaveSensitiveFieldsUnreadByDefault(): void
    {
        $detector = new DuplicateDetector([$this->rule('name'), $this->rule('birth', sensitive: true)], new Thresholds(6.0, 3.0));
        $left = new Record('a', ['name' => 'Marie', 'birth' => '1867-11-07']);
        $right = new Record('b', ['name' => 'Marie', 'birth' => '1867-11-07']);

        self::assertSame(FieldOutcome::Sensitive, $detector->candidatesFor($left, [$right])[0]->fields[1]->outcome);
        self::assertSame(FieldOutcome::Sensitive, $detector->scan([$left, $right])->comparisons[0]->fields[1]->outcome);
        self::assertSame(Verdict::Duplicate, $detector->candidatesFor($left, [$right], true)[0]->verdict);
        self::assertSame(Verdict::Duplicate, $detector->scan([$left, $right], true)->comparisons[0]->verdict);
    }

    #[DataProvider('blockingKeysOnTheBirthDate')]
    public function testABlockingKeyDoesNotReadASensitiveFieldUnlessAllowed(BlockingKeyInterface $birth, string $key): void
    {
        $detector = new DuplicateDetector([$this->rule('name'), $this->rule('birth', sensitive: true)], new Thresholds(6.0, 3.0), [$birth], limits: new Limits(blockSize: 2));
        $records = [
            new Record('a', ['name' => 'Marie', 'birth' => '1867-11-07']),
            new Record('b', ['name' => 'Marie', 'birth' => '1867-11-07']),
        ];

        $hidden = $detector->scan($records);
        self::assertSame(0, $hidden->compared);
        self::assertSame([], $hidden->comparisons);
        self::assertSame([], $detector->scan([...$records, new Record('c', ['birth' => '1867-11-07'])])->oversized);

        self::assertSame(1, $detector->scan($records, true)->compared);
        self::assertSame(['0:'.$key => 3], $detector->scan([...$records, new Record('c', ['birth' => '1867-11-07'])], true)->oversized);
    }

    /**
     * @return iterable<string, array{BlockingKeyInterface, string}>
     */
    public static function blockingKeysOnTheBirthDate(): iterable
    {
        yield 'the value' => [new FieldValue('birth'), '1867-11-07'];
        yield 'its first characters' => [new FieldPrefix('birth', 4), '1867'];
        yield 'a key of the application' => [new class implements BlockingKeyInterface {
            public function keys(Record $record): array
            {
                $birth = $record->value('birth');

                return null === $birth ? [] : [$birth];
            }
        }, '1867-11-07'];
    }

    public function testAScanSaysTheSensitiveFieldsItsKeysCouldNotRead(): void
    {
        $detector = new DuplicateDetector([$this->rule('name'), $this->rule('birth', sensitive: true), $this->rule('health', sensitive: true)], blocking: [new FieldValue('name'), new FieldPrefix('birth', 4), new FieldValue('birth'), new FieldValue('health')]);

        self::assertSame(['birth', 'health'], $detector->scan([])->withheld);
        self::assertFalse($detector->scan([])->isComplete());
        self::assertSame([], $detector->scan([], true)->withheld);
        self::assertTrue($detector->scan([], true)->isComplete());
    }

    public function testATruncatedScanAlsoSaysTheSensitiveFieldsItsKeysCouldNotRead(): void
    {
        $detector = new DuplicateDetector([$this->rule('name'), $this->rule('birth', sensitive: true)], blocking: [new FieldValue('name'), new FieldValue('birth')], limits: new Limits(pairs: 1));

        $result = $detector->scan([new Record('a', ['name' => 'Marie']), new Record('b', ['name' => 'Marie']), new Record('c', ['name' => 'Marie'])]);

        self::assertTrue($result->truncated);
        self::assertSame(['birth'], $result->withheld);
    }

    public function testAScanReadsAtMostTheBoundOnRecords(): void
    {
        $detector = new DuplicateDetector($this->rules(), limits: new Limits(records: 2));

        self::assertSame(1, $detector->scan([$this->person('a', 'M', null, null), $this->person('b', 'P', null, null)])->compared);

        $this->expectException(LimitReached::class);

        $detector->scan([$this->person('a', 'M', null, null), $this->person('b', 'P', null, null), $this->person('c', 'J', null, null)]);
    }

    public function testAScanRefusesARecordGivenTwice(): void
    {
        $this->expectException(InvalidRecord::class);
        $this->expectExceptionMessageIsOrContains('The record "a" is given twice.');

        $this->detector()->scan([$this->person('a', 'M', null, null), $this->person('b', 'P', null, null), $this->person('a', 'J', null, null)]);
    }

    public function testAScanChecksTheValuesBeforeComparing(): void
    {
        $detector = new DuplicateDetector($this->rules(), limits: new Limits(valueLength: 3));

        $this->expectException(InvalidRecord::class);
        $this->expectExceptionMessageIsOrContains('The field "name" of the record "b" is longer than 3 characters.');

        $detector->scan([$this->person('a', 'Al', null, null), $this->person('b', 'Marie', null, null)]);
    }

    public function testABlockingKeyGivenTwiceForARecordCountsOnce(): void
    {
        $detector = new DuplicateDetector($this->rules(), new Thresholds(6.0, 3.0), [new FieldValue('city'), new FieldValue('town')]);

        $result = $detector->scan([
            new Record('a', ['name' => 'Marie', 'city' => 'Paris', 'town' => 'Paris']),
            new Record('b', ['name' => 'Marie', 'city' => 'Paris', 'town' => 'Paris']),
        ]);

        self::assertSame(1, $result->compared);
        self::assertSame([], $result->oversized);
    }

    public function testEqualScoresComeInTheOrderOfTheirIdentifiers(): void
    {
        $detector = new DuplicateDetector($this->rules(), new Thresholds(6.0, 3.0));

        $result = $detector->scan([
            $this->person('c', 'Marie', 'm@example.org', 'Paris'),
            $this->person('a', 'Marie', 'm@example.org', 'Paris'),
            $this->person('b', 'Marie', 'm@example.org', 'Paris'),
        ]);

        self::assertSame([['a', 'b'], ['c', 'a'], ['c', 'b']], array_map(static fn (Comparison $comparison): array => [$comparison->left, $comparison->right], $result->comparisons));
    }

    private function detector(): DuplicateDetector
    {
        return new DuplicateDetector($this->rules(), new Thresholds(6.0, 3.0));
    }

    /**
     * @return list<Rule>
     */
    private function rules(): array
    {
        return [$this->rule('name'), $this->rule('email'), $this->rule('city')];
    }

    private function rule(string $field, bool $sensitive = false): Rule
    {
        return new Rule($field, new Exact(), [new Level(1.0, 0.8, 0.1), new Level(0.0, 0.1, 0.8)], [new Casefold()], $sensitive);
    }

    private function person(string $id, ?string $name, ?string $email, ?string $city): Record
    {
        return new Record($id, ['name' => $name, 'email' => $email, 'city' => $city]);
    }
}
