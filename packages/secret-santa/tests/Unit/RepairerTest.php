<?php

declare(strict_types=1);

namespace Phil\SecretSanta\Tests\Unit;

use Phil\SecretSanta\Constraints;
use Phil\SecretSanta\CyclePolicy;
use Phil\SecretSanta\Draw;
use Phil\SecretSanta\Drawer;
use Phil\SecretSanta\Exception\InvalidInput;
use Phil\SecretSanta\Exception\NoValidDraw;
use Phil\SecretSanta\Identifier;
use Phil\SecretSanta\Pair;
use Phil\SecretSanta\Repair;
use Phil\SecretSanta\Repairer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

#[CoversClass(Repairer::class)]
#[CoversClass(Repair::class)]
#[UsesClass(Constraints::class)]
#[UsesClass(Draw::class)]
#[UsesClass(Drawer::class)]
#[UsesClass(Identifier::class)]
#[UsesClass(NoValidDraw::class)]
#[UsesClass(Pair::class)]
final class RepairerTest extends TestCase
{
    public function testAWithdrawalBridgesItsGiverToItsReceiver(): void
    {
        $repair = new Repairer()->withdraw($this->loop('a', 'b', 'c', 'd'), 'b', randomizer: $this->random());

        self::assertEquals($this->loop('a', 'c', 'd'), $repair->draw);
        self::assertSame(['a'], $repair->changedGivers);
    }

    public function testAWithdrawalWithTheSecureSource(): void
    {
        $repair = new Repairer()->withdraw($this->loop('a', 'b', 'c', 'd'), 'b');

        self::assertEquals($this->loop('a', 'c', 'd'), $repair->draw);
    }

    public function testAWithdrawalMovesAnotherParticipantWhenTheBridgeIsForbidden(): void
    {
        $rules = Constraints::none()->forbid('a', 'c');

        foreach (CyclePolicy::cases() as $policy) {
            $repair = new Repairer()->withdraw($this->loop('a', 'b', 'c', 'd'), 'b', $rules, $policy, $this->random());

            self::assertEquals($this->loop('a', 'd', 'c'), $repair->draw);
            self::assertSame(['a', 'c', 'd'], $repair->changedGivers);
        }
    }

    public function testTheMovedParticipantRespectsEveryRule(): void
    {
        $draw = $this->loop('a', 'b', 'c', 'd', 'e', 'f');

        // Without the bridge a → c, only e can move between a and c: d → f, a → e → c.
        $rules = Constraints::none()->forbid('a', 'c')->forbid('a', 'd')->forbid('f', 'c')->forbid('c', 'e');

        for ($seed = 0; $seed < 20; ++$seed) {
            $repair = new Repairer()->withdraw($draw, 'b', $rules, CyclePolicy::SingleCycle, $this->random($seed));

            self::assertEquals($this->loop('a', 'e', 'c', 'd', 'f'), $repair->draw);
            self::assertSame(['a', 'd', 'e'], $repair->changedGivers);
        }
    }

    public function testEachRuleOfTheMoveIsChecked(): void
    {
        $draw = $this->loop('a', 'b', 'c', 'd', 'e');

        foreach ([['a', 'd'], ['d', 'c'], ['c', 'e']] as [$giver, $receiver]) {
            // d is the only candidate to move between a and c; one of its three new gifts is forbidden.
            $rules = Constraints::none()->forbid('a', 'c')->forbid('a', 'e')->forbid($giver, $receiver);

            try {
                new Repairer()->withdraw($draw, 'b', $rules, CyclePolicy::SingleCycle, $this->random());
                self::fail('Moving d breaks the rule '.$giver.' → '.$receiver.'.');
            } catch (NoValidDraw $noValidDraw) {
                self::assertSame('b', $noValidDraw->participant);
                self::assertSame('No small change of the draw absorbs this participant; draw again.', $noValidDraw->getMessage());
            }
        }
    }

    public function testTheGiverLeftAloneSlipsIntoAnotherLoop(): void
    {
        $draw = new Draw(['a' => 'b', 'b' => 'a', 'c' => 'd', 'd' => 'e', 'e' => 'c']);
        $rules = Constraints::none()->forbid('c', 'a')->forbid('d', 'a');
        $repair = new Repairer()->withdraw($draw, 'b', $rules, randomizer: $this->random());

        self::assertEquals(new Draw(['a' => 'c', 'c' => 'd', 'd' => 'e', 'e' => 'a']), $repair->draw);
        self::assertSame(['a', 'e'], $repair->changedGivers);
    }

    public function testTheGiverLeftAloneNeedsBothGiftsAllowed(): void
    {
        $draw = new Draw(['a' => 'b', 'b' => 'a', 'c' => 'd', 'd' => 'e', 'e' => 'c']);

        foreach ([Constraints::none()->keepApart('a', 'c', 'd', 'e'), Constraints::none()->forbid('c', 'a')->forbid('d', 'a')->forbid('a', 'c')] as $rules) {
            try {
                new Repairer()->withdraw($draw, 'b', $rules, randomizer: $this->random());
                self::fail('a fits nowhere.');
            } catch (NoValidDraw $noValidDraw) {
                self::assertSame('b', $noValidDraw->participant);
            }
        }
    }

    public function testTwoGiversSwapReceiversUnlessASingleLoopIsRequired(): void
    {
        $draw = new Draw(['a' => 'b', 'b' => 'c', 'c' => 'a', 'd' => 'e', 'e' => 'd']);
        $rules = Constraints::none()->forbid('a', 'c')->forbid('a', 'd');

        $repair = new Repairer()->withdraw($draw, 'b', $rules, CyclePolicy::AnyCycles, $this->random());
        self::assertEquals(new Draw(['a' => 'e', 'e' => 'd', 'd' => 'c', 'c' => 'a']), $repair->draw);
        self::assertSame(['a', 'd'], $repair->changedGivers);

        $repair = new Repairer()->withdraw($draw, 'b', $rules, CyclePolicy::PreferSingleCycle, $this->random());
        self::assertSame(['a', 'd'], $repair->changedGivers);

        $this->expectException(NoValidDraw::class);
        new Repairer()->withdraw($draw, 'b', $rules, CyclePolicy::SingleCycle, $this->random());
    }

    public function testTheSwapNeedsBothGiftsAllowed(): void
    {
        $draw = new Draw(['a' => 'b', 'b' => 'c', 'c' => 'a', 'd' => 'e', 'e' => 'd']);

        foreach ([['a', 'e'], ['d', 'c']] as [$giver, $receiver]) {
            $rules = Constraints::none()->forbid('a', 'c')->forbid('a', 'd')->forbid('e', 'c')->forbid($giver, $receiver);

            try {
                new Repairer()->withdraw($draw, 'b', $rules, CyclePolicy::AnyCycles, $this->random());
                self::fail('The swap breaks the rule '.$giver.' → '.$receiver.'.');
            } catch (NoValidDraw $refused) {
                self::assertInstanceOf(NoValidDraw::class, $refused);
            }
        }
    }

    public function testAWithdrawalFromTwoParticipantsIsImpossible(): void
    {
        try {
            new Repairer()->withdraw($this->loop('a', 'b'), 'a');
            self::fail('One participant is left.');
        } catch (NoValidDraw $noValidDraw) {
            self::assertSame('a', $noValidDraw->participant);
        }
    }

    public function testAWithdrawalFromThreeParticipants(): void
    {
        $repair = new Repairer()->withdraw($this->loop('a', 'b', 'c'), 'c', randomizer: $this->random());

        self::assertEquals($this->loop('a', 'b'), $repair->draw);
        self::assertSame(['b'], $repair->changedGivers);
    }

    public function testAWithdrawalOfSomeoneUnknownIsRefused(): void
    {
        $this->expectException(InvalidInput::class);
        $this->expectExceptionMessageIsOrContains('This participant is not in the draw.');

        new Repairer()->withdraw($this->loop('a', 'b', 'c'), 'z');
    }

    public function testAWithdrawalOfSomeoneUnknownFromTwoParticipantsIsRefused(): void
    {
        $this->expectException(InvalidInput::class);

        new Repairer()->withdraw($this->loop('a', 'b'), 'z');
    }

    public function testAWithdrawalFollowsTheRandomizerItIsGiven(): void
    {
        $draw = $this->loop('a', 'b', 'c', 'd', 'e', 'f', 'g', 'h');
        $rules = Constraints::none()->forbid('a', 'c');
        $repairer = new Repairer();

        for ($seed = 0; $seed < 20; ++$seed) {
            self::assertEquals(
                $repairer->withdraw($draw, 'b', $rules, randomizer: $this->random($seed)),
                $repairer->withdraw($draw, 'b', $rules, randomizer: $this->random($seed)),
            );
        }
    }

    public function testAJoinFollowsTheRandomizerItIsGiven(): void
    {
        $draw = $this->loop('a', 'b', 'c', 'd', 'e', 'f', 'g', 'h');
        $repairer = new Repairer();

        for ($seed = 0; $seed < 20; ++$seed) {
            self::assertEquals(
                $repairer->join($draw, 'z', randomizer: $this->random($seed)),
                $repairer->join($draw, 'z', randomizer: $this->random($seed)),
            );
        }
    }

    public function testWithdrawalsKeepARandomDrawValid(): void
    {
        $participants = array_map(static fn (int $i): string => 'p'.$i, range(0, 29));
        $rules = Constraints::none()->keepApartAll(array_chunk($participants, 3));

        for ($seed = 0; $seed < 10; ++$seed) {
            $draw = new Drawer()->draw($participants, $rules, CyclePolicy::SingleCycle, $this->random($seed));

            foreach (['p0', 'p7', 'p13', 'p21'] as $leaving) {
                $before = $draw;
                $repair = new Repairer()->withdraw($draw, $leaving, $rules, CyclePolicy::SingleCycle, $this->random($seed));
                $draw = $repair->draw;

                self::assertFalse($draw->has($leaving));
                self::assertTrue($draw->isSingleCycle());

                foreach ($draw->pairs() as $pair) {
                    self::assertTrue($rules->allows($pair->giver, $pair->receiver));

                    $changed = $before->receiverOf($pair->giver) !== $pair->receiver;
                    self::assertSame($changed, \in_array($pair->giver, $repair->changedGivers, true));
                }
            }
        }
    }

    public function testALateArrivalSlipsBetweenAGiverAndTheirReceiver(): void
    {
        $rules = Constraints::none()->forbid('a', 'z')->forbid('b', 'z');
        $repair = new Repairer()->join($this->loop('a', 'b', 'c'), 'z', $rules, $this->random());

        self::assertEquals($this->loop('a', 'b', 'c', 'z'), $repair->draw);
        self::assertSame(['c', 'z'], $repair->changedGivers);
    }

    public function testALateArrivalNeedsBothGiftsAllowed(): void
    {
        // c → z is the only gift to z; then z → a is forbidden.
        $rules = Constraints::none()->forbid('a', 'z')->forbid('b', 'z')->forbid('z', 'a');

        try {
            new Repairer()->join($this->loop('a', 'b', 'c'), 'z', $rules, $this->random());
            self::fail('z fits nowhere.');
        } catch (NoValidDraw $noValidDraw) {
            self::assertSame('z', $noValidDraw->participant);
        }
    }

    public function testALateArrivalWithTheSecureSource(): void
    {
        $repair = new Repairer()->join($this->loop('a', 'b'), 'c');

        self::assertCount(3, $repair->draw);
        self::assertTrue($repair->draw->isSingleCycle());
        self::assertContains('c', $repair->changedGivers);
    }

    public function testALateArrivalAlreadyInTheDrawIsRefused(): void
    {
        $this->expectException(InvalidInput::class);
        $this->expectExceptionMessageIsOrContains('This participant is already in the draw.');

        new Repairer()->join($this->loop('a', 'b'), 'a');
    }

    public function testALateArrivalIsChecked(): void
    {
        $this->expectException(InvalidInput::class);

        new Repairer()->join($this->loop('a', 'b'), '');
    }

    public function testAFullDrawTakesNobodyElse(): void
    {
        $participants = array_map(static fn (int $i): string => 'p'.$i, range(0, Draw::MAX_PARTICIPANTS - 1));
        $full = $this->loop(...$participants);
        self::assertCount(Draw::MAX_PARTICIPANTS - 1, new Repairer()->withdraw($full, 'p0')->draw);

        $this->expectException(InvalidInput::class);
        $this->expectExceptionMessageIsOrContains('A draw holds at most 1000 participants.');
        new Repairer()->join($full, 'late');
    }

    public function testAJoinBelowTheMaximum(): void
    {
        $participants = array_map(static fn (int $i): string => 'p'.$i, range(0, Draw::MAX_PARTICIPANTS - 2));

        self::assertCount(Draw::MAX_PARTICIPANTS, new Repairer()->join($this->loop(...$participants), 'late')->draw);
    }

    private function loop(string ...$participants): Draw
    {
        $receivers = [];
        $participants = array_values($participants);
        $n = \count($participants);

        foreach ($participants as $i => $participant) {
            $receivers[$participant] = $participants[($i + 1) % $n];
        }

        return new Draw($receivers);
    }

    private function random(int $seed = 1): Randomizer
    {
        return new Randomizer(new Mt19937($seed));
    }
}
