<?php

declare(strict_types=1);

namespace Phil\SecretSanta\Tests\Unit;

use Phil\SecretSanta\Constraints;
use Phil\SecretSanta\CyclePolicy;
use Phil\SecretSanta\Draw;
use Phil\SecretSanta\Drawer;
use Phil\SecretSanta\DrawSeed;
use Phil\SecretSanta\Exception\InvalidInput;
use Phil\SecretSanta\Exception\NoValidDraw;
use Phil\SecretSanta\Identifier;
use Phil\SecretSanta\JsonCodec;
use Phil\SecretSanta\Pair;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Random\Engine;
use Random\Engine\Mt19937;
use Random\Randomizer;
use ReflectionMethod;

#[CoversClass(Drawer::class)]
#[CoversClass(CyclePolicy::class)]
#[CoversClass(NoValidDraw::class)]
#[UsesClass(Constraints::class)]
#[UsesClass(Draw::class)]
#[UsesClass(DrawSeed::class)]
#[UsesClass(Identifier::class)]
#[UsesClass(JsonCodec::class)]
#[UsesClass(Pair::class)]
final class DrawerTest extends TestCase
{
    /**
     * @return iterable<string, array{int, int}>
     */
    public static function invalidSettings(): iterable
    {
        yield 'no shuffle' => [0, 1];
        yield 'too many shuffles' => [100_001, 1];
        yield 'no budget' => [1, 0];
        yield 'too large a budget' => [1, 100_000_001];
    }

    #[DataProvider('invalidSettings')]
    public function testRefusesSettingsOutOfBounds(int $shuffles, int $budget): void
    {
        $this->expectException(InvalidInput::class);

        new Drawer($shuffles, $budget);
    }

    public function testAcceptsSettingsAtTheirBounds(): void
    {
        $participants = ['a', 'b', 'c'];

        self::assertCount(3, new Drawer(1, 1)->draw($participants, null, CyclePolicy::PreferSingleCycle, $this->random()));
        self::assertCount(3, new Drawer(100_000, 100_000_000)->draw($participants, null, CyclePolicy::PreferSingleCycle, $this->random()));
    }

    public function testDrawsASingleLoopByDefault(): void
    {
        $participants = $this->people(12);
        $rules = Constraints::none()->keepApart('p0', 'p1', 'p2')->keepApart('p3', 'p4')->forbid('p5', 'p6');

        for ($seed = 0; $seed < 50; ++$seed) {
            $draw = new Drawer()->draw($participants, $rules, randomizer: $this->random($seed));

            self::assertSame($this->sorted($participants), $draw->participants());
            self::assertTrue($draw->isSingleCycle());
            $this->assertRespects($rules, $draw);
        }
    }

    public function testDrawsWithTheSecureSourceWithoutARandomizer(): void
    {
        $draw = new Drawer()->draw(['a', 'b', 'c', 'd']);

        self::assertTrue($draw->isSingleCycle());
        self::assertCount(4, $draw);
    }

    public function testEverySingleLoopCanComeOut(): void
    {
        $seen = [];

        for ($seed = 0; $seed < 200; ++$seed) {
            $seen[new JsonCodec()->encodeDraw(new Drawer()->draw(['a', 'b', 'c', 'd'], randomizer: $this->random($seed)))] = true;
        }

        self::assertCount(6, $seen, 'Four people form six single loops.');
    }

    public function testAnyCyclesGivesEveryCompleteDraw(): void
    {
        $seen = [];
        $mutual = false;

        for ($seed = 0; $seed < 400; ++$seed) {
            $draw = new Drawer()->draw(['a', 'b', 'c', 'd'], null, CyclePolicy::AnyCycles, $this->random($seed));
            $seen[new JsonCodec()->encodeDraw($draw)] = true;
            $mutual = $mutual || $draw->hasMutualPairs();
        }

        self::assertCount(9, $seen, 'Four people form nine complete draws.');
        self::assertTrue($mutual);
    }

    public function testTheOrderOfTheParticipantsChangesNothing(): void
    {
        $participants = $this->people(30);
        $reversed = array_reverse($participants);

        foreach (CyclePolicy::cases() as $policy) {
            self::assertEquals(
                new Drawer()->draw($participants, null, $policy, $this->random(7)),
                new Drawer()->draw($reversed, null, $policy, $this->random(7)),
            );
        }
    }

    public function testASeedDrawsTheSameOnEveryServer(): void
    {
        $seed = DrawSeed::fromHex(str_repeat('0123456789abcdef', 4));
        $participants = ['ana', 'ben', 'chloé', 'david', 'emma', 'félix'];
        $rules = Constraints::none()->keepApart('ana', 'ben');
        $draw = new Drawer()->drawWithSeed($participants, $seed, $rules);

        self::assertEquals($draw, new Drawer()->drawWithSeed(array_reverse($participants), $seed, $rules));
        self::assertSame(
            '{"v":1,"pairs":[["ana","félix"],["ben","david"],["chloé","ana"],["david","chloé"],["emma","ben"],["félix","emma"]]}',
            new JsonCodec()->encodeDraw($draw),
        );
        self::assertSame(
            '{"v":1,"pairs":[["ana","david"],["ben","félix"],["chloé","emma"],["david","ana"],["emma","ben"],["félix","chloé"]]}',
            new JsonCodec()->encodeDraw(new Drawer()->drawWithSeed($participants, $seed, $rules, CyclePolicy::AnyCycles)),
        );
    }

    public function testTwoParticipantsGiveToEachOther(): void
    {
        $draw = new Drawer()->draw(['a', 'b'], null, CyclePolicy::SingleCycle, $this->random());

        self::assertSame('b', $draw->receiverOf('a'));
        self::assertSame('a', $draw->receiverOf('b'));
    }

    public function testNamesAParticipantWithNobodyToGiveTo(): void
    {
        $rules = Constraints::none()->forbid('b', 'a')->forbid('b', 'c');

        try {
            new Drawer()->draw(['a', 'b', 'c'], $rules, randomizer: $this->random());
            self::fail('Nobody is left for b.');
        } catch (NoValidDraw $noValidDraw) {
            self::assertSame('b', $noValidDraw->participant);
            self::assertSame('The rules leave no receiver for one participant.', $noValidDraw->getMessage());
        }
    }

    public function testNamesAParticipantWithNobodyToReceiveFrom(): void
    {
        $rules = Constraints::none()->forbid('a', 'c')->forbid('b', 'c');

        try {
            new Drawer()->draw(['a', 'b', 'c'], $rules, randomizer: $this->random());
            self::fail('Nobody is left to give to c.');
        } catch (NoValidDraw $noValidDraw) {
            self::assertSame('c', $noValidDraw->participant);
            self::assertSame('The rules leave no giver for one participant.', $noValidDraw->getMessage());
        }
    }

    public function testAGroupTooLargeLeavesNoDraw(): void
    {
        $participants = $this->people(9);

        foreach (CyclePolicy::cases() as $policy) {
            try {
                new Drawer(5)->draw($participants, Constraints::none()->keepApart('p0', 'p1', 'p2', 'p3', 'p4'), $policy, $this->random());
                self::fail('Five of nine people cannot all give outside their group.');
            } catch (NoValidDraw $noValidDraw) {
                self::assertNull($noValidDraw->participant);
                self::assertSame('No draw gives every participant one gift under these rules.', $noValidDraw->getMessage());
            }
        }
    }

    public function testHalfInOneGroupStillGivesASingleLoop(): void
    {
        $participants = $this->people(40);
        $rules = Constraints::none()->keepApart(...\array_slice($participants, 0, 20));

        for ($seed = 0; $seed < 10; ++$seed) {
            $draw = new Drawer(1)->draw($participants, $rules, CyclePolicy::SingleCycle, $this->random($seed));

            self::assertTrue($draw->isSingleCycle());
            $this->assertRespects($rules, $draw);
        }
    }

    public function testASingleLoopNotFoundWithinTheBudget(): void
    {
        $participants = $this->people(40);
        $rules = Constraints::none()->keepApart(...\array_slice($participants, 0, 20));

        try {
            new Drawer(1, 1)->draw($participants, $rules, CyclePolicy::SingleCycle, $this->random());
            self::fail('One pair looked at joins no loops.');
        } catch (NoValidDraw $noValidDraw) {
            self::assertNull($noValidDraw->participant);
            self::assertSame('No single loop was found under these rules: loosen them, or allow several loops.', $noValidDraw->getMessage());
        }
    }

    public function testPreferringASingleLoopFallsBackToSeveralLoops(): void
    {
        $participants = $this->people(40);
        $rules = Constraints::none()->keepApart(...\array_slice($participants, 0, 20));
        $loops = 0;

        for ($seed = 0; $seed < 10; ++$seed) {
            $draw = new Drawer(1, 1)->draw($participants, $rules, CyclePolicy::PreferSingleCycle, $this->random($seed));
            $this->assertRespects($rules, $draw);
            $loops = max($loops, \count($draw->cycles()));
        }

        self::assertGreaterThan(1, $loops);
    }

    public function testNoSingleLoopExistsButACompleteDrawDoes(): void
    {
        // a and b may only give to each other, c and d too: two loops or nothing.
        $rules = Constraints::none()->forbidAll([
            new Pair('a', 'c'), new Pair('a', 'd'), new Pair('b', 'c'), new Pair('b', 'd'),
            new Pair('c', 'a'), new Pair('c', 'b'), new Pair('d', 'a'), new Pair('d', 'b'),
        ]);
        $expected = new Draw(['a' => 'b', 'b' => 'a', 'c' => 'd', 'd' => 'c']);

        self::assertEquals($expected, new Drawer()->draw(['a', 'b', 'c', 'd'], $rules, CyclePolicy::PreferSingleCycle, $this->random()));
        self::assertEquals($expected, new Drawer()->draw(['a', 'b', 'c', 'd'], $rules, CyclePolicy::AnyCycles, $this->random()));

        $this->expectException(NoValidDraw::class);
        new Drawer()->draw(['a', 'b', 'c', 'd'], $rules, CyclePolicy::SingleCycle, $this->random());
    }

    public function testTheMatchingFindsTheOnlyCompleteDraw(): void
    {
        // Each person may give only to the next one or the one after: the matching, not the shuffles, finds a draw.
        $participants = $this->people(60);
        $pairs = [];

        foreach ($participants as $i => $giver) {
            foreach ($participants as $j => $receiver) {
                if ($j !== ($i + 1) % 60 && $j !== ($i + 2) % 60) {
                    $pairs[] = new Pair($giver, $receiver);
                }
            }
        }

        $rules = Constraints::none()->forbidAll($pairs);

        foreach ([CyclePolicy::AnyCycles, CyclePolicy::PreferSingleCycle] as $policy) {
            for ($seed = 0; $seed < 5; ++$seed) {
                $this->assertRespects($rules, new Drawer(3)->draw($participants, $rules, $policy, $this->random($seed)));
            }
        }
    }

    public function testAThousandParticipantsInHouseholds(): void
    {
        $participants = $this->people(Draw::MAX_PARTICIPANTS);
        $rules = Constraints::none()->keepApartAll(array_chunk($participants, 4));
        $draw = new Drawer()->draw($participants, $rules, CyclePolicy::SingleCycle, $this->random());

        self::assertCount(Draw::MAX_PARTICIPANTS, $draw);
        self::assertTrue($draw->isSingleCycle());
        $this->assertRespects($rules, $draw);
    }

    public function testRefusesInvalidParticipants(): void
    {
        foreach ([['a'], ['a', 'a'], ['a', '']] as $participants) {
            try {
                new Drawer()->draw($participants);
                self::fail('The participants are refused.');
            } catch (InvalidInput $refused) {
                self::assertInstanceOf(InvalidInput::class, $refused);
            }
        }
    }

    public function testRefusesMoreThanTheMaximum(): void
    {
        $this->expectException(InvalidInput::class);

        new Drawer()->draw($this->people(Draw::MAX_PARTICIPANTS + 1));
    }

    public function testPolicyValues(): void
    {
        self::assertSame(['single', 'prefer-single', 'any'], array_map(static fn (CyclePolicy $policy): string => $policy->value, CyclePolicy::cases()));
    }

    private function assertRespects(Constraints $rules, Draw $draw): void
    {
        foreach ($draw->pairs() as $pair) {
            self::assertTrue($rules->allows($pair->giver, $pair->receiver), $pair->giver.' → '.$pair->receiver);
        }
    }

    public function testTheMatchingKeepsLookingPastAFreeFirstReceiver(): void
    {
        $rules = Constraints::none()->forbid('p2', 'p3');

        self::assertSame(
            '{"v":1,"pairs":[["p0","p2"],["p1","p3"],["p2","p1"],["p3","p0"]]}',
            new JsonCodec()->encodeDraw(new Drawer(1, 1000)->draw($this->people(4), $rules, CyclePolicy::AnyCycles, $this->random(6))),
        );
    }

    public function testTheMatchingStopsAtTheFirstFreeReceiverOfAGiver(): void
    {
        $rules = Constraints::none()->forbid('p2', 'p3')->forbid('p0', 'p1')->forbid('p2', 'p1');

        self::assertSame(
            '{"v":1,"pairs":[["p0","p3"],["p1","p2"],["p2","p0"],["p3","p1"]]}',
            new JsonCodec()->encodeDraw(new Drawer(1, 1000)->draw($this->people(4), $rules, CyclePolicy::AnyCycles, $this->random(2))),
        );
    }

    public function testAnyCyclesShufflesAsManyTimesAsItIsAllowedBeforeTheMatching(): void
    {
        $people = $this->people(4);
        $engine = new CountingEngine();
        $fixed = new Randomizer($engine)->shuffleArray([0, 1, 2, 3]);
        $perShuffle = $engine->calls;
        $rules = Constraints::none();

        foreach ($fixed as $giver => $receiver) {
            $rules = $rules->forbid($people[$giver], $people[$receiver]);
        }

        $allowed = [];

        foreach ($rules->blockedAmong($people) as $blocked) {
            $allowed[] = array_diff_key(array_fill(0, 4, true), $blocked);
        }

        $engine->calls = 0;
        new ReflectionMethod(Drawer::class, 'matching')->invoke(new Drawer(), $allowed, 4, new Randomizer($engine));
        $perMatching = $engine->calls;

        foreach ([1, 2, 3] as $attempts) {
            $engine->calls = 0;
            new Drawer($attempts)->draw($people, $rules, CyclePolicy::AnyCycles, new Randomizer($engine));

            self::assertSame($attempts * $perShuffle + $perMatching, $engine->calls);
        }
    }

    public function testJoiningLoopsLooksAtEveryGiverIncludingTheFirstAndTheLast(): void
    {
        $merged = new ReflectionMethod(Drawer::class, 'merged');
        $loops = [1, 0, 3, 2];

        $first = [[3 => true], [0 => true], [1 => true], [2 => true]];
        self::assertSame([[3, 0, 1, 2], true], $merged->invoke(new Drawer(), $loops, $first, 4, $this->random()));

        $last = [[1 => true], [2 => true], [3 => true], [0 => true]];
        self::assertSame([[1, 2, 3, 0], true], $merged->invoke(new Drawer(), $loops, $last, 4, $this->random()));
    }

    public function testJoiningLoopsStopsWhenNoSwapJoinsThem(): void
    {
        $allowed = [[1 => true], [0 => true], [3 => true], [2 => true]];

        self::assertSame(
            [[1, 0, 3, 2], false],
            new ReflectionMethod(Drawer::class, 'merged')->invoke(new Drawer(), [1, 0, 3, 2], $allowed, 4, $this->random()),
        );
    }

    public function testASwapIsLookedForPastGiversOfTheSameLoop(): void
    {
        self::assertSame([0, 2], $this->joiningSwap(1_000));
    }

    public function testTheLastPairOfTheBudgetIsStillLookedAt(): void
    {
        self::assertSame([0, 2], $this->joiningSwap(1));
        self::assertNull($this->joiningSwap(0));
    }

    /**
     * @return array{int, int}|null
     */
    private function joiningSwap(int $budget): ?array
    {
        $everyone = [[1 => true, 2 => true, 3 => true], [0 => true, 2 => true, 3 => true], [0 => true, 1 => true, 3 => true], [0 => true, 1 => true, 2 => true]];

        /** @var array{int, int}|null $swap */
        $swap = new ReflectionMethod(Drawer::class, 'joiningSwap')->invokeArgs(new Drawer(), [[1, 0, 3, 2], [0, 0, 2, 2], $everyone, [0, 1, 2, 3], &$budget]);

        return $swap;
    }

    private function random(int $seed = 1): Randomizer
    {
        return new Randomizer(new Mt19937($seed));
    }

    /**
     * @return list<string>
     */
    private function people(int $n): array
    {
        return array_map(static fn (int $i): string => 'p'.$i, range(0, $n - 1));
    }

    /**
     * @param list<string> $ids
     *
     * @return list<string>
     */
    private function sorted(array $ids): array
    {
        sort($ids, \SORT_STRING);

        return $ids;
    }
}

/**
 * A source that always gives zero and counts how many numbers it was asked for.
 */
final class CountingEngine implements Engine
{
    public int $calls = 0;

    public function generate(): string
    {
        ++$this->calls;

        return "\0\0\0\0";
    }
}
