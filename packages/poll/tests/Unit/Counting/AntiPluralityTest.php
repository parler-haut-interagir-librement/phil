<?php

declare(strict_types=1);

namespace Phil\Poll\Tests\Unit\Counting;

use Phil\Poll\Ballot;
use Phil\Poll\BallotKind;
use Phil\Poll\Counting\AntiPlurality;
use Phil\Poll\Exception\InvalidBallot;
use Phil\Poll\Exception\InvalidPoll;
use Phil\Poll\PollRules;
use Phil\Poll\Tests\Unit\Ballots;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AntiPlurality::class)]
final class AntiPluralityTest extends TestCase
{
    public function testTheMethod(): void
    {
        $method = new AntiPlurality();

        self::assertSame('anti_plurality', $method->name());
        self::assertTrue($method->supports(BallotKind::Ranked));
        self::assertFalse($method->supports(BallotKind::Single));
        self::assertFalse($method->supports(BallotKind::Multiple));
        self::assertFalse($method->supports(BallotKind::Scale));
    }

    public function testTheOptionFewestBallotsPutLastComesFirst(): void
    {
        $rules = PollRules::ranked(['narration', 'dialogue', 'setting']);
        $result = new AntiPlurality()->count($rules, Ballots::of([
            [5, ['setting', 'dialogue', 'narration']],
            [3, ['narration', 'setting', 'dialogue']],
            [1, ['dialogue', 'narration', 'setting']],
        ]));

        self::assertSame(['anti_plurality', 9, 0], [$result->method, $result->ballots, $result->abstentions]);
        self::assertSame([['setting', 1, 1], ['dialogue', 3, 2], ['narration', 5, 3]], Ballots::standings($result));
        self::assertSame(['setting'], $result->winners());
    }

    public function testTiedLastPlacesShareTheFirstPlace(): void
    {
        $result = new AntiPlurality()->count(PollRules::ranked(['a', 'b', 'c']), Ballots::of([[3, ['a', 'b', 'c']], [3, ['b', 'c', 'a']], [3, ['c', 'a', 'b']]]));

        self::assertSame([['a', 3, 1], ['b', 3, 1], ['c', 3, 1]], Ballots::standings($result));
    }

    public function testARankingThatLeavesOutOneOptionPutsItLastAndAShorterOneGivesNoLastPlace(): void
    {
        $rules = PollRules::ranked(['a', 'b', 'c', 'd'], 1, 4, true);
        $result = new AntiPlurality()->count($rules, Ballots::of([[2, ['a', 'b', 'c']], [1, ['d', 'c', 'a']], [4, ['a', 'b']], [1, []]]));

        self::assertSame([8, 1], [$result->ballots, $result->abstentions]);
        self::assertSame([['a', 0, 1], ['c', 0, 1], ['b', 1, 3], ['d', 2, 4]], Ballots::standings($result));
    }

    public function testOnlyRankedBallotsAreCounted(): void
    {
        $this->expectExceptionObject(InvalidPoll::because('The anti-plurality count counts ranked ballots only.'));

        new AntiPlurality()->count(PollRules::multiple(['a', 'b']), []);
    }

    public function testAnUnknownChoiceIsRefused(): void
    {
        $this->expectException(InvalidBallot::class);

        new AntiPlurality()->count(PollRules::ranked(['a', 'b']), [Ballot::of(['x'])]);
    }
}
