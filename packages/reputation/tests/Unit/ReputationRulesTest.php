<?php

declare(strict_types=1);

namespace Phil\Reputation\Tests\Unit;

use DateTimeZone;
use Phil\Reputation\Exception\InvalidReputation;
use Phil\Reputation\Exception\InvalidReputationRules;
use Phil\Reputation\RecognitionKind;
use Phil\Reputation\ReputationRules;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReputationRules::class)]
#[CoversClass(InvalidReputationRules::class)]
#[CoversClass(InvalidReputation::class)]
final class ReputationRulesTest extends TestCase
{
    public function testTheDefaultsStartAtOneUnderADailyCap(): void
    {
        $rules = new ReputationRules([new RecognitionKind('helpful', 10)]);

        self::assertSame(1, $rules->startingPoints);
        self::assertSame(1, $rules->floor);
        self::assertSame(200, $rules->dailyCap);
        self::assertSame(5, $rules->serialThreshold);
        self::assertSame('UTC', $rules->timezone->getName());
        self::assertSame(['helpful'], array_keys($rules->kinds));
    }

    public function testTheDefaultRulesSuitQuestionsAndAnswers(): void
    {
        $rules = ReputationRules::default();

        self::assertSame(['helpful', 'accepted', 'edit_approved'], array_keys($rules->kinds));
        self::assertSame(10, $rules->kind('helpful')->points);
        self::assertTrue($rules->kind('helpful')->capped);
        self::assertSame(15, $rules->kind('accepted')->points);
        self::assertFalse($rules->kind('accepted')->capped);
        self::assertSame(2, $rules->kind('edit_approved')->points);
        self::assertTrue($rules->kind('edit_approved')->capped);
    }

    public function testAnUnknownKindIsRefused(): void
    {
        $this->expectException(InvalidReputation::class);
        $this->expectExceptionMessageIsOrContains('The rules have no kind of recognition "downvote".');

        ReputationRules::default()->kind('downvote');
    }

    public function testTheBoundsAreAccepted(): void
    {
        $kinds = [];

        for ($i = 0; $i < 32; ++$i) {
            $kinds[] = new RecognitionKind('kind_'.$i, 1);
        }

        $highest = new ReputationRules($kinds, 1000, 1000, 100_000, 100);
        $lowest = new ReputationRules([new RecognitionKind('helpful', 1)], 0, 0, 1, 2);

        self::assertCount(32, $highest->kinds);
        self::assertSame(1000, $highest->startingPoints);
        self::assertSame(1000, $highest->floor);
        self::assertSame(100_000, $highest->dailyCap);
        self::assertSame(100, $highest->serialThreshold);
        self::assertSame(0, $lowest->startingPoints);
        self::assertSame(0, $lowest->floor);
        self::assertSame(1, $lowest->dailyCap);
        self::assertSame(2, $lowest->serialThreshold);
    }

    /**
     * @return iterable<string, array{int, int, int, int, string}>
     */
    public static function outOfBounds(): iterable
    {
        yield 'negative start' => [-1, 0, 200, 5, 'A member starts with 0 to 1000 points.'];
        yield 'start over 1000' => [1001, 1, 200, 5, 'A member starts with 0 to 1000 points.'];
        yield 'negative floor' => [1, -1, 200, 5, 'The floor is from zero up to the starting points.'];
        yield 'floor over the start' => [1, 2, 200, 5, 'The floor is from zero up to the starting points.'];
        yield 'no cap' => [1, 1, 0, 5, 'The daily cap is 1 to 100000 points.'];
        yield 'cap too high' => [1, 1, 100_001, 5, 'The daily cap is 1 to 100000 points.'];
        yield 'threshold of one' => [1, 1, 200, 1, 'The serial voting threshold is 2 to 100 recognitions.'];
        yield 'threshold too high' => [1, 1, 200, 101, 'The serial voting threshold is 2 to 100 recognitions.'];
    }

    #[DataProvider('outOfBounds')]
    public function testValuesOutOfBoundsAreRefused(int $start, int $floor, int $cap, int $threshold, string $message): void
    {
        $this->expectException(InvalidReputationRules::class);
        $this->expectExceptionMessageIsOrContains($message);

        new ReputationRules([new RecognitionKind('helpful', 10)], $start, $floor, $cap, $threshold);
    }

    public function testRulesNameAtLeastOneKind(): void
    {
        $this->expectException(InvalidReputationRules::class);
        $this->expectExceptionMessageIsOrContains('The rules name 1 to 32 kinds of recognition.');

        new ReputationRules([]);
    }

    public function testRulesNameAtMostThirtyTwoKinds(): void
    {
        $kinds = [];

        for ($i = 0; $i < 33; ++$i) {
            $kinds[] = new RecognitionKind('kind_'.$i, 1);
        }

        $this->expectException(InvalidReputationRules::class);
        $this->expectExceptionMessageIsOrContains('The rules name 1 to 32 kinds of recognition.');

        new ReputationRules($kinds);
    }

    public function testAKindIsNamedOnce(): void
    {
        $this->expectException(InvalidReputationRules::class);
        $this->expectExceptionMessageIsOrContains('The kind "helpful" is named twice.');

        new ReputationRules([new RecognitionKind('helpful', 10), new RecognitionKind('helpful', 5)]);
    }

    public function testRulesAreReadFromAConfiguration(): void
    {
        $rules = ReputationRules::fromArray([
            'starting_points' => 10,
            'floor' => 5,
            'daily_cap' => 50,
            'serial_threshold' => 3,
            'timezone' => 'America/Toronto',
            'kinds' => [
                'helpful' => 5,
                'accepted' => ['points' => 20, 'capped' => false],
                'thanked' => ['points' => 1],
            ],
        ]);

        self::assertSame(10, $rules->startingPoints);
        self::assertSame(5, $rules->floor);
        self::assertSame(50, $rules->dailyCap);
        self::assertSame(3, $rules->serialThreshold);
        self::assertSame('America/Toronto', $rules->timezone->getName());
        self::assertSame(5, $rules->kind('helpful')->points);
        self::assertTrue($rules->kind('helpful')->capped);
        self::assertSame(20, $rules->kind('accepted')->points);
        self::assertFalse($rules->kind('accepted')->capped);
        self::assertSame(1, $rules->kind('thanked')->points);
        self::assertTrue($rules->kind('thanked')->capped);
    }

    public function testAConfigurationTakesTheDefaultsOfWhatItLeavesOut(): void
    {
        $rules = ReputationRules::fromArray(['kinds' => ['helpful' => 10]]);

        self::assertSame(1, $rules->startingPoints);
        self::assertSame(1, $rules->floor);
        self::assertSame(200, $rules->dailyCap);
        self::assertSame(5, $rules->serialThreshold);
        self::assertSame('UTC', $rules->timezone->getName());
    }

    /**
     * @return iterable<string, array{array<array-key, mixed>, string}>
     */
    public static function refusedConfigurations(): iterable
    {
        yield 'unknown key' => [['kinds' => ['helpful' => 10], 'karma' => true], 'The rules have no key "karma".'];
        yield 'no kinds' => [[], 'The rules name their kinds of recognition under "kinds".'];
        yield 'kinds not a map' => [['kinds' => 'helpful'], 'The rules name their kinds of recognition under "kinds".'];
        yield 'empty kinds' => [['kinds' => []], 'The rules name their kinds of recognition under "kinds".'];
        yield 'kind as text' => [['kinds' => ['helpful' => 'ten']], 'The kind "helpful" gives its points, or a map of "points" and "capped".'];
        yield 'unknown kind key' => [['kinds' => ['helpful' => ['points' => 10, 'weight' => 2]]], 'The kind "helpful" has no key "weight".'];
        yield 'points missing' => [['kinds' => ['helpful' => ['capped' => true]]], 'The kind "helpful" gives its "points" as a whole number.'];
        yield 'points as text' => [['kinds' => ['helpful' => ['points' => '10']]], 'The kind "helpful" gives its "points" as a whole number.'];
        yield 'capped as text' => [['kinds' => ['helpful' => ['points' => 10, 'capped' => 'no']]], 'The key "capped" of the kind "helpful" is true or false.'];
        yield 'negative points' => [['kinds' => ['helpful' => -10]], 'The kind "helpful" earns 1 to 1000 points.'];
        yield 'kind as a number' => [['kinds' => [10]], 'The kind "0" is refused'];
        yield 'kind badly named before badly given' => [['kinds' => ['Helpful' => 'ten']], 'The kind "Helpful" is refused'];
        yield 'unknown numbered key' => [['kinds' => ['helpful' => 10], 3 => true], 'The rules have no key "3".'];
        yield 'unknown numbered kind key' => [['kinds' => ['helpful' => ['points' => 10, 3 => true]]], 'The kind "helpful" has no key "3".'];
        yield 'starting points as text' => [['kinds' => ['helpful' => 10], 'starting_points' => '1'], 'The key "starting_points" is a whole number.'];
        yield 'floor as a float' => [['kinds' => ['helpful' => 10], 'floor' => 1.0], 'The key "floor" is a whole number.'];
        yield 'cap as text' => [['kinds' => ['helpful' => 10], 'daily_cap' => 'none'], 'The key "daily_cap" is a whole number.'];
        yield 'threshold as null' => [['kinds' => ['helpful' => 10], 'serial_threshold' => false], 'The key "serial_threshold" is a whole number.'];
        yield 'time zone as a number' => [['kinds' => ['helpful' => 10], 'timezone' => 5], 'The key "timezone" names a time zone, such as "UTC" or "America/Toronto".'];
        yield 'empty time zone' => [['kinds' => ['helpful' => 10], 'timezone' => ''], 'The key "timezone" names a time zone'];
        yield 'time zone too long' => [['kinds' => ['helpful' => 10], 'timezone' => str_repeat('A', 65)], 'The key "timezone" names a time zone'];
        yield 'unknown time zone' => [['kinds' => ['helpful' => 10], 'timezone' => 'Mars/Olympus'], 'The time zone "Mars/Olympus" is unknown.'];
        yield 'floor over the start' => [['kinds' => ['helpful' => 10], 'floor' => 2], 'The floor is from zero up to the starting points.'];
    }

    /**
     * @param array<array-key, mixed> $config
     */
    #[DataProvider('refusedConfigurations')]
    public function testAConfigurationIsReadStrictly(array $config, string $message): void
    {
        $this->expectException(InvalidReputationRules::class);
        $this->expectExceptionMessageIsOrContains($message);

        ReputationRules::fromArray($config);
    }

    public function testAConfigurationNamesAtMostThirtyTwoKindsBeforeAnyIsRead(): void
    {
        $kinds = [];

        for ($i = 0; $i < 33; ++$i) {
            $kinds['Kind'.$i] = 1;
        }

        $this->expectException(InvalidReputationRules::class);
        $this->expectExceptionMessageIsOrContains('The rules name 1 to 32 kinds of recognition.');

        ReputationRules::fromArray(['kinds' => $kinds]);
    }

    public function testAConfigurationAcceptsThirtyTwoKinds(): void
    {
        $kinds = [];

        for ($i = 0; $i < 32; ++$i) {
            $kinds['kind_'.$i] = 1;
        }

        self::assertCount(32, ReputationRules::fromArray(['kinds' => $kinds])->kinds);
    }

    public function testAnUnknownKeyIsQuotedShortened(): void
    {
        $this->expectExceptionMessageIsOrContains('The rules have no key "'.str_repeat('k', 79).'…".');

        ReputationRules::fromArray(['kinds' => ['helpful' => 10], str_repeat('k', 100) => 1]);
    }

    public function testAnUnknownKindKeyIsQuotedShortened(): void
    {
        $this->expectExceptionMessageIsOrContains('The kind "helpful" has no key "'.str_repeat('k', 79).'…".');

        ReputationRules::fromArray(['kinds' => ['helpful' => ['points' => 1, str_repeat('k', 100) => 1]]]);
    }

    #[TestWith([64, true])]
    #[TestWith([65, false])]
    public function testATimeZoneNameIsAtMostSixtyFourBytes(int $length, bool $accepted): void
    {
        $name = 'America/'.str_repeat('x', $length - 8);

        try {
            ReputationRules::fromArray(['kinds' => ['helpful' => 10], 'timezone' => $name]);
            self::fail('An unknown zone is refused.');
        } catch (InvalidReputationRules $invalidReputationRules) {
            $expected = $accepted ? 'The time zone "'.$name.'" is unknown.' : 'The key "timezone" names a time zone, such as "UTC" or "America/Toronto".';
            self::assertSame($expected, $invalidReputationRules->getMessage());
        }
    }

    public function testAnOffsetIsATimeZone(): void
    {
        self::assertEquals(new DateTimeZone('+05:00'), ReputationRules::fromArray(['kinds' => ['helpful' => 10], 'timezone' => '+05:00'])->timezone);
    }
}
