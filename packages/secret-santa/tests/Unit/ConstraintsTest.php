<?php

declare(strict_types=1);

namespace Phil\SecretSanta\Tests\Unit;

use Phil\SecretSanta\Constraints;
use Phil\SecretSanta\Draw;
use Phil\SecretSanta\Exception\InvalidInput;
use Phil\SecretSanta\Identifier;
use Phil\SecretSanta\Pair;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Constraints::class)]
#[UsesClass(Draw::class)]
#[UsesClass(Identifier::class)]
#[UsesClass(Pair::class)]
final class ConstraintsTest extends TestCase
{
    public function testNoRuleAllowsEveryoneButOneself(): void
    {
        $rules = Constraints::none();

        self::assertTrue($rules->allows('a', 'b'));
        self::assertFalse($rules->allows('a', 'a'));
        self::assertSame(0, $rules->size());
        self::assertSame([], $rules->forbiddenPairs());
        self::assertSame([], $rules->groups());
    }

    public function testForbidKeepsOneDirection(): void
    {
        $none = Constraints::none();
        $rules = $none->forbid('a', 'b');

        self::assertFalse($rules->allows('a', 'b'));
        self::assertTrue($rules->allows('b', 'a'));
        self::assertTrue($none->allows('a', 'b'), 'The rules are values.');
        self::assertEquals([new Pair('a', 'b')], $rules->forbiddenPairs());
        self::assertSame(1, $rules->size());
    }

    public function testForbidMutualKeepsBothDirections(): void
    {
        $rules = Constraints::none()->forbidMutual('a', 'b');

        self::assertFalse($rules->allows('a', 'b'));
        self::assertFalse($rules->allows('b', 'a'));
        self::assertTrue($rules->allows('a', 'c'));
        self::assertEquals([new Pair('a', 'b'), new Pair('b', 'a')], $rules->forbiddenPairs());
        self::assertSame(2, $rules->size());
    }

    public function testARepeatedOrSelfPairAddsNothing(): void
    {
        $rules = Constraints::none()->forbidAll([new Pair('a', 'b'), new Pair('a', 'b'), new Pair('c', 'c'), new Pair('b', 'a')]);

        self::assertSame(2, $rules->size());
        self::assertEquals([new Pair('a', 'b'), new Pair('b', 'a')], $rules->forbiddenPairs());
        self::assertSame(2, $rules->forbid('a', 'b')->size());
    }

    public function testForbidChecksIdentifiers(): void
    {
        $this->expectException(InvalidInput::class);

        Constraints::none()->forbid('a', '');
    }

    public function testForbidChecksTheGiver(): void
    {
        $this->expectException(InvalidInput::class);

        Constraints::none()->forbid('', 'a');
    }

    public function testKeepApartForbidsEveryPairOfAGroup(): void
    {
        $rules = Constraints::none()->keepApart('c', 'a', 'b')->keepApart('d', 'e');

        foreach ([['a', 'b'], ['b', 'a'], ['a', 'c'], ['c', 'b'], ['d', 'e'], ['e', 'd']] as [$giver, $receiver]) {
            self::assertFalse($rules->allows($giver, $receiver), $giver.' → '.$receiver);
        }

        foreach ([['a', 'd'], ['e', 'c'], ['a', 'z']] as [$giver, $receiver]) {
            self::assertTrue($rules->allows($giver, $receiver), $giver.' → '.$receiver);
        }

        self::assertSame([['a', 'b', 'c'], ['d', 'e']], $rules->groups());
        self::assertSame(5, $rules->size());
        self::assertSame([], $rules->forbiddenPairs());
    }

    public function testAParticipantInSeveralGroups(): void
    {
        $rules = Constraints::none()->keepApart('a', 'b')->keepApart('c', 'd')->keepApart('e', 'f')->keepApart('a', 'e');

        self::assertFalse($rules->allows('a', 'e'));
        self::assertFalse($rules->allows('e', 'a'));
        self::assertFalse($rules->allows('a', 'b'));
        self::assertFalse($rules->allows('f', 'e'));
        self::assertTrue($rules->allows('a', 'f'));
        self::assertTrue($rules->allows('f', 'a'));
        self::assertTrue($rules->allows('b', 'e'));
        self::assertTrue($rules->allows('c', 'a'));
    }

    public function testAGroupHasTwoDistinctMembersAtLeast(): void
    {
        foreach ([['a'], ['a', 'a']] as $members) {
            try {
                Constraints::none()->keepApart(...$members);
                self::fail('The group is refused.');
            } catch (InvalidInput $refused) {
                self::assertInstanceOf(InvalidInput::class, $refused);
            }
        }
    }

    public function testAvoidRepeatingForbidsLastGifts(): void
    {
        $rules = Constraints::none()->avoidRepeating(new Draw(['a' => 'b', 'b' => 'c', 'c' => 'a']));

        self::assertFalse($rules->allows('a', 'b'));
        self::assertFalse($rules->allows('c', 'a'));
        self::assertTrue($rules->allows('b', 'a'));
        self::assertSame(3, $rules->size());
    }

    public function testHoldsAtMostTheMaximumOfRules(): void
    {
        $pairs = [];

        for ($i = 0; $i < Constraints::MAX_RULES; ++$i) {
            $pairs[] = new Pair('g'.intdiv($i, 1_000), 'r'.($i % 1_000));
        }

        $full = Constraints::none()->forbidAll($pairs);
        self::assertSame(Constraints::MAX_RULES, $full->size());
        self::assertSame(Constraints::MAX_RULES, $full->forbid('g0', 'r0')->size(), 'A pair already held adds nothing.');

        foreach ([static fn (): Constraints => $full->forbid('x', 'y'), static fn (): Constraints => $full->keepApart('x', 'y')] as $more) {
            try {
                $more();
                self::fail('The rules are full.');
            } catch (InvalidInput $invalidInput) {
                self::assertSame('A set of rules holds at most 100000 forbidden pairs and group memberships.', $invalidInput->getMessage());
            }
        }
    }

    public function testGroupMembershipsCountTowardsTheMaximum(): void
    {
        $groups = [];

        for ($i = 0; $i < Constraints::MAX_RULES / 2; ++$i) {
            $groups[] = ['a'.$i, 'b'.$i];
        }

        $full = Constraints::none()->keepApartAll($groups);
        self::assertSame(Constraints::MAX_RULES, $full->size());

        $this->expectException(InvalidInput::class);
        $full->forbid('x', 'y');
    }

    public function testAGroupThatOverflowsIsRefused(): void
    {
        $pairs = [];

        for ($i = 0; $i < Constraints::MAX_RULES - 2; ++$i) {
            $pairs[] = new Pair('g'.intdiv($i, 1_000), 'r'.($i % 1_000));
        }

        $rules = Constraints::none()->forbidAll($pairs);
        self::assertSame(Constraints::MAX_RULES, $rules->keepApart('x', 'y')->size());

        $this->expectException(InvalidInput::class);
        $rules->keepApart('x', 'y', 'z');
    }

    public function testBlockedAmongReadsPositions(): void
    {
        $rules = Constraints::none()
            ->forbid('a', 'c')
            ->forbid('a', 'z')
            ->forbid('z', 'b')
            ->keepApart('b', 'd', 'y')
            ->keepApart('x', 'y');

        self::assertSame([
            [0 => true, 2 => true],
            [1 => true, 3 => true],
            [2 => true],
            [3 => true, 1 => true],
        ], $rules->blockedAmong(['a', 'b', 'c', 'd']));
    }
}
