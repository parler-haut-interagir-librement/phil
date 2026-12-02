<?php

declare(strict_types=1);

namespace Phil\TrustLevels\Tests\Unit;

use DateInterval;
use Phil\TrustLevels\Duration;
use Phil\TrustLevels\Exception\InvalidTrustLadder;
use Phil\TrustLevels\Exception\InvalidTrustLevel;
use Phil\TrustLevels\Level;
use Phil\TrustLevels\Privilege;
use Phil\TrustLevels\Requirement;
use Phil\TrustLevels\RequirementKind;
use Phil\TrustLevels\TrustLadder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(TrustLadder::class)]
#[CoversClass(Privilege::class)]
final class TrustLadderTest extends TestCase
{
    public function testTheLevelsAreOrderedAsWritten(): void
    {
        $ladder = $this->ladder();

        self::assertSame('newcomer', $ladder->entry()->name);
        self::assertTrue($ladder->has('member'));
        self::assertFalse($ladder->has('elder'));
        self::assertSame('member', $ladder->level('member')->name);
        self::assertSame('member', $ladder->above('basic')?->name);
        self::assertNull($ladder->above('leader'));
        self::assertSame('basic', $ladder->below('member')?->name);
        self::assertSame('newcomer', $ladder->below('basic')?->name);
        self::assertNull($ladder->below('newcomer'));
        self::assertTrue($ladder->isAtLeast('member', 'member'));
        self::assertTrue($ladder->isAtLeast('member', 'basic'));
        self::assertFalse($ladder->isAtLeast('basic', 'member'));
    }

    public function testAPrivilegeOpensAtItsLevelAndAbove(): void
    {
        $ladder = $this->ladder();

        self::assertFalse($ladder->allows('newcomer', 'post_links'));
        self::assertTrue($ladder->allows('basic', 'post_links'));
        self::assertTrue($ladder->allows('leader', 'post_links'));
        self::assertFalse($ladder->allows('leader', 'unknown'));
        self::assertSame('member', $ladder->minimumFor('create_group'));
        self::assertNull($ladder->minimumFor('unknown'));
        self::assertSame([], $ladder->privilegesAt('newcomer'));
        self::assertSame(['post_links'], $ladder->privilegesAt('basic'));
        self::assertSame(['post_links', 'create_group'], $ladder->privilegesAt('member'));
        self::assertSame(['post_links', 'create_group', 'hide_content'], $ladder->privilegesAt('leader'));
    }

    public function testAnUnknownLevelIsRefused(): void
    {
        $ladder = $this->ladder();

        foreach ([
            static fn (): mixed => $ladder->level('elder'),
            static fn (): mixed => $ladder->isAtLeast('elder', 'basic'),
            static fn (): mixed => $ladder->isAtLeast('basic', 'elder'),
            static fn (): mixed => $ladder->above('elder'),
            static fn (): mixed => $ladder->below('elder'),
            static fn (): mixed => $ladder->privilegesAt('elder'),
        ] as $call) {
            try {
                $call();
                self::fail('An unknown level is refused.');
            } catch (InvalidTrustLevel $refused) {
                self::assertSame('The ladder has no level "elder".', $refused->getMessage());
            }
        }
    }

    public function testTheDurationsDefaultToThreeDaysAndThirtyDays(): void
    {
        $ladder = $this->ladder();

        self::assertSame(259_200, Duration::seconds($ladder->newcomerPeriod));
        self::assertSame(2_592_000, Duration::seconds($ladder->grace));
        self::assertSame($ladder->grace, $ladder->graceOf($ladder->level('member')));

        $own = new DateInterval('P7D');
        $ladder = new TrustLadder([new Level('newcomer'), new Level('member', grace: $own)], [], new DateInterval('P1D'), new DateInterval('P2D'));

        self::assertSame(86_400, Duration::seconds($ladder->newcomerPeriod));
        self::assertSame(172_800, Duration::seconds($ladder->grace));
        self::assertSame($own, $ladder->graceOf($ladder->level('member')));
    }

    /**
     * @return iterable<string, array{list<Level>, array<string, string>, string}>
     */
    public static function refusedLadders(): iterable
    {
        yield 'no level' => [[], [], 'A ladder has 1 to 16 levels.'];
        yield 'seventeen levels' => [array_map(static fn (int $i): Level => new Level('l'.$i), range(0, 16)), [], 'A ladder has 1 to 16 levels.'];
        yield 'twice the same' => [[new Level('a'), new Level('b'), new Level('b')], [], 'The ladder names the level "b" twice.'];
        yield 'entry with requirements' => [[new Level('a', [Requirement::atLeast('posts', 1)])], [], 'The entry level "a" is where every member starts: it asks for nothing and is not granted by hand.'];
        yield 'manual entry' => [[new Level('a', manual: true)], [], 'The entry level "a" is where every member starts: it asks for nothing and is not granted by hand.'];
        yield 'unknown level' => [[new Level('a')], ['post_links' => 'b'], 'The privilege "post_links" opens at the level "b", which the ladder does not have.'];
        yield 'bad privilege' => [[new Level('a')], ['Post' => 'a'], 'The name "Post" is refused'];
        yield 'sixty-five privileges' => [[new Level('a')], array_fill_keys(array_map(static fn (int $i): string => 'p'.$i, range(0, 64)), 'a'), 'A ladder opens at most 64 privileges.'];
    }

    /**
     * @param list<Level>           $levels
     * @param array<string, string> $privileges
     */
    #[DataProvider('refusedLadders')]
    public function testALadderIsChecked(array $levels, array $privileges, string $message): void
    {
        $this->expectException(InvalidTrustLadder::class);
        $this->expectExceptionMessageIsOrContains($message);

        new TrustLadder($levels, $privileges);
    }

    public function testTheLimitsAreInclusive(): void
    {
        $levels = array_map(static fn (int $i): Level => new Level('l'.$i), range(0, 15));
        $privileges = array_fill_keys(array_map(static fn (int $i): string => 'p'.$i, range(0, 63)), 'l0');

        $ladder = new TrustLadder($levels, $privileges);

        self::assertCount(16, $ladder->levels);
        self::assertCount(64, $ladder->privileges);
    }

    public function testTheDefaultLadder(): void
    {
        $ladder = TrustLadder::default();

        self::assertSame(['newcomer', 'basic', 'member', 'regular', 'leader'], array_map(static fn (Level $level): string => $level->name, $ladder->levels));
        self::assertSame([], $ladder->level('basic')->keeps);
        self::assertTrue($ladder->level('leader')->manual);
        self::assertSame('basic', $ladder->minimumFor(Privilege::POST_LINKS));
        self::assertSame('basic', $ladder->minimumFor(Privilege::POST_IMAGES));
        self::assertSame('member', $ladder->minimumFor(Privilege::CREATE_GROUP));
        self::assertSame('regular', $ladder->minimumFor(Privilege::HIDE_CONTENT));
        self::assertSame('regular', $ladder->minimumFor(Privilege::PSEUDONYM));
        self::assertCount(3, $ladder->level('regular')->requires);
        self::assertCount(2, $ladder->level('regular')->keeps);
    }

    public function testALadderIsReadFromConfiguration(): void
    {
        $ladder = TrustLadder::fromArray([
            'newcomer_period' => 'P5D',
            'grace' => 'P10D',
            'levels' => [
                ['name' => 'newcomer'],
                ['name' => 'basic', 'requires' => ['member_for' => 'P1D', 'at_least' => ['posts' => 1]], 'keeps' => []],
                ['name' => 'member', 'requires' => ['at_least' => ['posts' => 10, 'days' => 5], 'at_most' => ['reports' => 0]], 'grace' => 'P60D'],
                ['name' => 'leader', 'manual' => true],
            ],
            'privileges' => ['post_links' => 'basic', 'create_group' => 'member'],
        ]);

        self::assertSame(432_000, Duration::seconds($ladder->newcomerPeriod));
        self::assertSame(864_000, Duration::seconds($ladder->grace));
        self::assertSame(['post_links' => 'basic', 'create_group' => 'member'], $ladder->privileges);

        $basic = $ladder->level('basic');
        self::assertSame([RequirementKind::MemberFor, RequirementKind::AtLeast], array_map(static fn (Requirement $r): RequirementKind => $r->kind, $basic->requires));
        self::assertSame(86_400, $basic->requires[0]->value);
        self::assertSame('posts', $basic->requires[1]->metric);
        self::assertSame([], $basic->keeps);

        $member = $ladder->level('member');
        self::assertSame(['posts:10', 'days:5', 'reports:0'], array_map(static fn (Requirement $r): string => $r->metric.':'.$r->value, $member->requires));
        self::assertSame(RequirementKind::AtMost, $member->requires[2]->kind);
        self::assertSame($member->requires, $member->keeps);
        self::assertSame(5_184_000, Duration::seconds($ladder->graceOf($member)));
        self::assertTrue($ladder->level('leader')->manual);
        self::assertFalse($member->manual);
    }

    public function testTheLimitsOfAConfigurationAreInclusive(): void
    {
        $sixteen = array_fill_keys(array_map(static fn (int $i): string => 'm'.$i, range(0, 15)), 1);
        $ladder = TrustLadder::fromArray([
            'levels' => [
                ['name' => 'l0'],
                ['name' => 'l1', 'requires' => ['at_least' => $sixteen], 'keeps' => ['at_most' => $sixteen]],
                ...array_map(static fn (int $i): array => ['name' => 'l'.$i], range(2, 15)),
            ],
        ]);

        self::assertCount(16, $ladder->levels);
        self::assertCount(16, $ladder->level('l1')->requires);
        self::assertCount(16, $ladder->level('l1')->keeps);
    }

    public function testTheSmallestConfiguration(): void
    {
        $ladder = TrustLadder::fromArray(['levels' => [['name' => 'only']]]);

        self::assertSame('only', $ladder->entry()->name);
        self::assertSame([], $ladder->privileges);
        self::assertSame(259_200, Duration::seconds($ladder->newcomerPeriod));
    }

    /**
     * @return iterable<string, array{array<array-key, mixed>, string}>
     */
    public static function refusedConfigurations(): iterable
    {
        $entry = ['name' => 'newcomer'];

        yield 'unknown key' => [['levels' => [$entry], 'colour' => 'red'], 'The ladder takes only levels, privileges, newcomer_period, grace; "colour" is unknown.'];
        yield 'no levels' => [[], 'The ladder lists its levels under "levels", from the entry level up.'];
        yield 'levels not a list' => [['levels' => ['a' => $entry]], 'The ladder lists its levels under "levels", from the entry level up.'];
        yield 'levels a string' => [['levels' => 'newcomer'], 'The ladder lists its levels under "levels", from the entry level up.'];
        yield 'seventeen levels' => [['levels' => array_fill(0, 17, $entry)], 'A ladder has 1 to 16 levels.'];
        yield 'seventeen levels, the last one unreadable' => [['levels' => [$entry, ...array_map(static fn (int $i): array => ['name' => 'l'.$i], range(1, 15)), 'x']], 'A ladder has 1 to 16 levels.'];
        yield 'privileges a string' => [['levels' => [$entry], 'privileges' => 'all'], 'The privileges map each name to the lowest level that opens it.'];
        yield 'privilege to a number' => [['levels' => [$entry], 'privileges' => ['post_links' => 1]], 'The privileges map each name to the lowest level that opens it.'];
        yield 'level a string' => [['levels' => ['newcomer']], 'Each level is a map with its "name".'];
        yield 'level unknown key' => [['levels' => [['name' => 'a', 'colour' => 'red']]], 'A level takes only name, requires, keeps, manual, grace; "colour" is unknown.'];
        yield 'level without a name' => [['levels' => [[]]], 'Each level is a map with its "name", and "manual" is true or false.'];
        yield 'manual a string' => [['levels' => [$entry, ['name' => 'b', 'manual' => 'yes']]], 'Each level is a map with its "name", and "manual" is true or false.'];
        yield 'requires a string' => [['levels' => [$entry, ['name' => 'b', 'requires' => 'posts']]], 'The requirements of the level "b" are a map.'];
        yield 'keeps a string' => [['levels' => [$entry, ['name' => 'b', 'keeps' => 'posts']]], 'The requirements of the level "b" are a map.'];
        yield 'requirement unknown key' => [['levels' => [$entry, ['name' => 'b', 'requires' => ['reads' => 3]]]], 'The requirements of the level "b" takes only member_for, at_least, at_most; "reads" is unknown.'];
        yield 'member_for a number' => [['levels' => [$entry, ['name' => 'b', 'requires' => ['member_for' => 3]]]], '"member_for" is a duration in ISO 8601, as "P7D".'];
        yield 'at_least a number' => [['levels' => [$entry, ['name' => 'b', 'requires' => ['at_least' => 3]]]], '"at_least" maps at most 16 metrics to a count.'];
        yield 'at_most seventeen' => [['levels' => [$entry, ['name' => 'b', 'requires' => ['at_most' => array_fill_keys(array_map(static fn (int $i): string => 'm'.$i, range(0, 16)), 1)]]]], '"at_most" maps at most 16 metrics to a count.'];
        yield 'count a string' => [['levels' => [$entry, ['name' => 'b', 'requires' => ['at_least' => ['posts' => '3']]]]], '"at_least" maps each metric to a whole number.'];
        yield 'grace a number' => [['levels' => [$entry], 'grace' => 30], '"grace" is a duration in ISO 8601, as "P30D".'];
        yield 'bad duration' => [['levels' => [$entry], 'newcomer_period' => '3 days'], 'A duration is written in ISO 8601'];
        yield 'bad level name' => [['levels' => [['name' => 'New comer']]], 'The name "New comer" is refused'];
        yield 'bad metric' => [['levels' => [$entry, ['name' => 'b', 'requires' => ['at_least' => [3 => 1]]]]], 'The name "3" is refused'];
    }

    /**
     * @param array<array-key, mixed> $config
     */
    #[DataProvider('refusedConfigurations')]
    public function testAConfigurationIsChecked(array $config, string $message): void
    {
        $this->expectException(InvalidTrustLadder::class);
        $this->expectExceptionMessageIsOrContains($message);

        TrustLadder::fromArray($config);
    }

    public function testTheDefaultLadderAsksForTheseThresholds(): void
    {
        $ladder = TrustLadder::default();

        self::assertEquals([], $ladder->level('newcomer')->requires);
        self::assertEquals([Requirement::memberFor('P1D'), Requirement::atLeast('approved_contributions', 1)], $ladder->level('basic')->requires);
        self::assertEquals([Requirement::memberFor('P14D'), Requirement::atLeast('approved_contributions', 10), Requirement::atMost('upheld_reports_90d', 0)], $ladder->level('member')->requires);
        self::assertEquals([Requirement::atMost('upheld_reports_90d', 2)], $ladder->level('member')->keeps);
        self::assertEquals([Requirement::memberFor('P60D'), Requirement::atLeast('contributions_90d', 20), Requirement::atMost('upheld_reports_90d', 0)], $ladder->level('regular')->requires);
        self::assertEquals([Requirement::atLeast('contributions_90d', 15), Requirement::atMost('upheld_reports_90d', 1)], $ladder->level('regular')->keeps);
    }

    public function testANumericKeyIsAnUnknownKeyNotAnError(): void
    {
        try {
            TrustLadder::fromArray(['levels' => [['name' => 'a']], 5 => 1]);
            self::fail('An unknown key is refused.');
        } catch (InvalidTrustLadder $invalidTrustLadder) {
            self::assertStringEndsWith('"5" is unknown.', $invalidTrustLadder->getMessage());
        }
    }

    public function testTheMessageShortensALongUnknownKey(): void
    {
        try {
            TrustLadder::fromArray(['levels' => [['name' => 'a']], str_repeat('k', 60) => 1]);
            self::fail('An unknown key is refused.');
        } catch (InvalidTrustLadder $invalidTrustLadder) {
            self::assertStringEndsWith('"'.str_repeat('k', 39).'…" is unknown.', $invalidTrustLadder->getMessage());
        }
    }

    private function ladder(): TrustLadder
    {
        return new TrustLadder(
            [new Level('newcomer'), new Level('basic', [Requirement::atLeast('posts', 1)]), new Level('member', [Requirement::atLeast('posts', 10)]), new Level('leader', manual: true)],
            ['post_links' => 'basic', 'create_group' => 'member', 'hide_content' => 'leader'],
        );
    }
}
