<?php

declare(strict_types=1);

namespace Phil\Milestones\Tests\Unit;

use DateTimeImmutable;
use JsonException;
use Phil\Milestones\Exception\InvalidUnlock;
use Phil\Milestones\Goal;
use Phil\Milestones\Unlocks;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Unlocks::class)]
#[CoversClass(InvalidUnlock::class)]
final class UnlocksTest extends TestCase
{
    public function testNone(): void
    {
        $none = Unlocks::none();

        self::assertCount(0, $none);
        self::assertSame([], $none->ids());
        self::assertFalse($none->isUnlocked('a'));
        self::assertNull($none->unlockedAt('a'));
        self::assertFalse($none->isClosed());
        self::assertNull($none->closedAt());
        self::assertSame('{"unlocked":{},"closed":null}', $none->toString());
    }

    public function testUnlockingKeepsTheFirstInstant(): void
    {
        $first = new DateTimeImmutable('@1800000000');
        $unlocks = Unlocks::none()->with('b', $first)->with('100', $first)->with('a', new DateTimeImmutable('@1800000100'));
        $again = $unlocks->with('b', new DateTimeImmutable('@1900000000'));

        self::assertSame($unlocks, $again, 'unlocking again changes nothing');
        self::assertSame(['b', '100', 'a'], $unlocks->ids());
        self::assertCount(3, $unlocks);
        self::assertTrue($unlocks->isUnlocked('100'));
        self::assertSame($first, $unlocks->unlockedAt('b'));
        self::assertSame('{"unlocked":{"b":1800000000,"100":1800000000,"a":1800000100},"closed":null}', $unlocks->toString());
        self::assertCount(0, Unlocks::none(), 'unlocks are immutable');
    }

    public function testWithout(): void
    {
        $at = new DateTimeImmutable('@1800000000');
        $closed = new DateTimeImmutable('@1800009999');
        $unlocks = Unlocks::none()->with('a', $at)->with('b', $at)->closed($closed);
        $withdrawn = $unlocks->without('a');

        self::assertSame(['b'], $withdrawn->ids());
        self::assertSame($closed, $withdrawn->closedAt(), 'withdrawing keeps the close');
        self::assertSame(['a', 'b'], $unlocks->ids());
        self::assertSame(['a', 'b'], $unlocks->without('unknown')->ids());
    }

    public function testClosing(): void
    {
        $at = new DateTimeImmutable('@1800000000');
        $first = new DateTimeImmutable('@1800005000');
        $closed = Unlocks::none()->with('a', $at)->closed($first);

        self::assertTrue($closed->isClosed());
        self::assertSame($first, $closed->closedAt());
        self::assertSame($first, $closed->closed(new DateTimeImmutable('@1900000000'))->closedAt(), 'the first close is kept');
        self::assertSame(['a'], $closed->ids());
        self::assertSame('{"unlocked":{"a":1800000000},"closed":1800005000}', $closed->toString());
    }

    public function testAClosedGoalUnlocksNothing(): void
    {
        $closed = Unlocks::none()->closed(new DateTimeImmutable('@1800000000'));

        $this->expectException(InvalidUnlock::class);
        $this->expectExceptionMessageIsOrContains('The goal is closed: the milestone "a" can no longer unlock.');

        $closed->with('a', new DateTimeImmutable('@1800000001'));
    }

    public function testOnlyAMilestoneIdentifierUnlocks(): void
    {
        $this->expectException(InvalidUnlock::class);
        $this->expectExceptionMessageIsOrContains('Only a milestone identifier unlocks.');

        Unlocks::none()->with('Not an id', new DateTimeImmutable('@1800000000'));
    }

    public function testTheNumberOfUnlocksIsBounded(): void
    {
        $at = new DateTimeImmutable('@1800000000');
        $unlocks = Unlocks::none();

        for ($i = 1; $i <= Goal::MAX_MILESTONES; ++$i) {
            $unlocks = $unlocks->with('m'.$i, $at);
        }

        self::assertCount(Goal::MAX_MILESTONES, $unlocks);
        self::assertSame($unlocks, $unlocks->with('m1', $at), 'unlocking again at the limit changes nothing');
        self::assertLessThanOrEqual(Unlocks::MAX_STORED_LENGTH, \strlen(Unlocks::none()->toString()) + Goal::MAX_MILESTONES * (64 + 16));

        $this->expectException(InvalidUnlock::class);
        $this->expectExceptionMessageIsOrContains('A goal holds at most 200 unlocks.');

        $unlocks->with('one-more', $at);
    }

    public function testRoundTrip(): void
    {
        $unlocks = Unlocks::none()
            ->with('b', new DateTimeImmutable('@1800000000'))
            ->with('7', new DateTimeImmutable('@0'))
            ->with('a', new DateTimeImmutable('@253402300799'))
            ->closed(new DateTimeImmutable('@1800000500'));
        $read = Unlocks::fromString($unlocks->toString());

        self::assertSame(['b', '7', 'a'], $read->ids());
        self::assertSame(1800000000, $read->unlockedAt('b')?->getTimestamp());
        self::assertSame(0, $read->unlockedAt('7')?->getTimestamp());
        self::assertSame(253402300799, $read->unlockedAt('a')?->getTimestamp());
        self::assertSame(1800000500, $read->closedAt()?->getTimestamp());
        self::assertSame($unlocks->toString(), $read->toString());
    }

    public function testReadingAnOpenGoal(): void
    {
        $read = Unlocks::fromString('{"unlocked":{"a":5},"closed":null}');

        self::assertFalse($read->isClosed());
        self::assertSame(['a'], $read->ids());
    }

    public function testReadingAClosedGoalKeepsItsUnlocks(): void
    {
        $read = Unlocks::fromString('{"unlocked":{"a":5,"b":6},"closed":7}');

        self::assertSame(['a', 'b'], $read->ids());
        self::assertSame(7, $read->closedAt()?->getTimestamp());
    }

    public function testReadingTheLongestText(): void
    {
        $text = '{"unlocked":{},"closed":null}'.str_repeat(' ', Unlocks::MAX_STORED_LENGTH - 29);

        self::assertSame(Unlocks::MAX_STORED_LENGTH, \strlen($text));
        self::assertCount(0, Unlocks::fromString($text));
    }

    public function testATooLongTextIsRefused(): void
    {
        $this->expectException(InvalidUnlock::class);
        $this->expectExceptionMessageIsOrContains('Stored unlocks are at most 32768 bytes long.');

        Unlocks::fromString('{"unlocked":{},"closed":null}'.str_repeat(' ', Unlocks::MAX_STORED_LENGTH - 28));
    }

    public function testATextThatIsNotJsonIsRefused(): void
    {
        try {
            Unlocks::fromString('{"unlocked":');
            self::fail('A damaged text is refused.');
        } catch (InvalidUnlock $invalidUnlock) {
            self::assertSame('Stored unlocks are not JSON.', $invalidUnlock->getMessage());
            self::assertInstanceOf(JsonException::class, $invalidUnlock->getPrevious());
        }
    }

    public function testATextTooDeepIsRefused(): void
    {
        $this->expectExceptionMessageIsOrContains('Stored unlocks are not JSON.');

        Unlocks::fromString('{"unlocked":{"a":{"b":1}},"closed":null}');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function damagedTexts(): iterable
    {
        $shape = 'Stored unlocks are an object of "unlocked", an object, then "closed".';
        $id = 'Stored unlocks hold an identifier that is not a milestone identifier.';
        $instant = 'Stored unlocks hold an instant that is not a Unix time from 1970 to 9999.';

        yield 'a list' => ['[]', $shape];
        yield 'a string' => ['"a"', $shape];
        yield 'null' => ['null', $shape];
        yield 'an empty object' => ['{}', $shape];
        yield 'no close' => ['{"unlocked":{}}', $shape];
        yield 'no unlocks' => ['{"closed":null}', $shape];
        yield 'keys swapped' => ['{"closed":null,"unlocked":{}}', $shape];
        yield 'one key more' => ['{"unlocked":{},"closed":null,"x":1}', $shape];
        yield 'unlocks as a list' => ['{"unlocked":[5],"closed":null}', $shape];
        yield 'unlocks as an empty list' => ['{"unlocked":[],"closed":null}', $shape];
        yield 'unlocks as null' => ['{"unlocked":null,"closed":null}', $shape];
        yield 'an empty identifier' => ['{"unlocked":{"":5},"closed":null}', $id];
        yield 'an uppercase identifier' => ['{"unlocked":{"A":5},"closed":null}', $id];
        yield 'a close as text' => ['{"unlocked":{},"closed":"5"}', $instant];
        yield 'a close as a float' => ['{"unlocked":{},"closed":5.0}', $instant];
        yield 'a negative close' => ['{"unlocked":{},"closed":-1}', $instant];
        yield 'an unlock as text' => ['{"unlocked":{"a":"5"},"closed":null}', $instant];
        yield 'an unlock as null' => ['{"unlocked":{"a":null},"closed":null}', $instant];
        yield 'an unlock as true' => ['{"unlocked":{"a":true},"closed":null}', $instant];
        yield 'a negative unlock' => ['{"unlocked":{"a":-1},"closed":null}', $instant];
        yield 'an unlock after 9999' => ['{"unlocked":{"a":253402300800},"closed":null}', $instant];
    }

    #[DataProvider('damagedTexts')]
    public function testDamagedTextsAreRefused(string $text, string $message): void
    {
        $this->expectException(InvalidUnlock::class);
        $this->expectExceptionMessageIsOrContains($message);

        Unlocks::fromString($text);
    }

    public function testTooManyStoredUnlocksAreRefused(): void
    {
        $unlocked = [];

        for ($i = 0; $i <= Goal::MAX_MILESTONES; ++$i) {
            $unlocked[] = '"m'.$i.'":1';
        }

        $this->expectExceptionMessageIsOrContains('A goal holds at most 200 unlocks.');

        Unlocks::fromString('{"unlocked":{'.implode(',', $unlocked).'},"closed":null}');
    }

    public function testAStoredDuplicateKeepsOneUnlock(): void
    {
        self::assertSame(['a'], Unlocks::fromString('{"unlocked":{"a":1,"a":2},"closed":null}')->ids());
    }

    public function testAStoredClosedGoalStillReadsItsUnlocks(): void
    {
        self::assertSame(['a'], Unlocks::fromString('{"unlocked":{"a":1},"closed":0}')->ids());
    }
}
