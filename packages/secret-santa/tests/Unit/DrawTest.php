<?php

declare(strict_types=1);

namespace Phil\SecretSanta\Tests\Unit;

use Phil\SecretSanta\Draw;
use Phil\SecretSanta\Exception\InvalidInput;
use Phil\SecretSanta\Identifier;
use Phil\SecretSanta\Pair;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Draw::class)]
#[CoversClass(Pair::class)]
#[UsesClass(Identifier::class)]
final class DrawTest extends TestCase
{
    public function testHoldsOneGiftPerParticipantInByteOrder(): void
    {
        $draw = new Draw(['c' => 'a', 'a' => 'b', 'b' => 'c']);

        self::assertSame(['a', 'b', 'c'], $draw->participants());
        self::assertEquals([new Pair('a', 'b'), new Pair('b', 'c'), new Pair('c', 'a')], $draw->pairs());
        self::assertSame('b', $draw->receiverOf('a'));
        self::assertSame('c', $draw->giverOf('a'));
        self::assertTrue($draw->has('b'));
        self::assertFalse($draw->has('d'));
        self::assertCount(3, $draw);
    }

    public function testNumericIdentifiersStayStrings(): void
    {
        $draw = new Draw(['10' => '9', '9' => '10']);

        self::assertSame(['10', '9'], $draw->participants());
        self::assertSame('9', $draw->receiverOf('10'));
        self::assertSame('10', $draw->giverOf('9'));
        self::assertSame([['10', '9']], $draw->cycles());
    }

    public function testFromPairs(): void
    {
        $draw = Draw::fromPairs([new Pair('b', 'a'), new Pair('a', 'b')]);

        self::assertSame('a', $draw->receiverOf('b'));
    }

    public function testFromPairsRefusesAGiverTwice(): void
    {
        $this->expectException(InvalidInput::class);
        $this->expectExceptionMessageIsOrContains('Every participant gives exactly one gift.');

        Draw::fromPairs([new Pair('a', 'b'), new Pair('b', 'a'), new Pair('a', 'c')]);
    }

    /**
     * @return iterable<string, array{array<array-key, mixed>, string}>
     */
    public static function invalidDraws(): iterable
    {
        yield 'one participant' => [['a' => 'a'], 'Give from 2 to 1000 participants.'];
        yield 'a receiver who gives nothing' => [['a' => 'b', 'b' => 'c'], 'Every receiver of a draw is also one of its givers.'];
        yield 'a gift to oneself' => [['a' => 'a', 'b' => 'c', 'c' => 'b'], 'Nobody gives a gift to themselves.'];
        yield 'two gifts to one receiver' => [['a' => 'b', 'b' => 'a', 'c' => 'a'], 'Every participant receives exactly one gift.'];
        yield 'a receiver that is not a string' => [['a' => 1, 'b' => 'a'], 'Every receiver of a draw is also one of its givers.'];
        yield 'an invalid identifier' => [["a\n" => 'b', 'b' => "a\n"], 'A participant identifier is 1 to 255 bytes of UTF-8 without control characters.'];
    }

    /**
     * @param array<array-key, mixed> $receivers
     */
    #[DataProvider('invalidDraws')]
    public function testRefuses(array $receivers, string $message): void
    {
        $this->expectException(InvalidInput::class);
        $this->expectExceptionMessageIsOrContains($message);

        new Draw($receivers);
    }

    public function testRefusesMoreThanTheMaximum(): void
    {
        $this->expectException(InvalidInput::class);

        new Draw($this->loop(Draw::MAX_PARTICIPANTS + 1));
    }

    public function testHoldsTheMaximum(): void
    {
        self::assertCount(Draw::MAX_PARTICIPANTS, new Draw($this->loop(Draw::MAX_PARTICIPANTS)));
    }

    public function testUnknownParticipantsAreRefused(): void
    {
        $draw = new Draw(['a' => 'b', 'b' => 'a']);

        foreach ([$draw->receiverOf(...), $draw->giverOf(...)] as $read) {
            try {
                $read('z');
                self::fail('The participant is not in the draw.');
            } catch (InvalidInput $invalidInput) {
                self::assertSame('This participant is not in the draw.', $invalidInput->getMessage());
            }
        }
    }

    public function testCyclesStartFromTheirFirstGiverInByteOrder(): void
    {
        $draw = new Draw(['e' => 'd', 'd' => 'e', 'a' => 'c', 'c' => 'b', 'b' => 'a']);

        self::assertSame([['a', 'c', 'b'], ['d', 'e']], $draw->cycles());
        self::assertFalse($draw->isSingleCycle());
        self::assertTrue($draw->hasMutualPairs());
    }

    public function testASingleLoop(): void
    {
        $draw = new Draw(['a' => 'c', 'c' => 'd', 'd' => 'b', 'b' => 'a']);

        self::assertSame([['a', 'c', 'd', 'b']], $draw->cycles());
        self::assertTrue($draw->isSingleCycle());
        self::assertFalse($draw->hasMutualPairs());
    }

    public function testTwoLoopsWithoutMutualPairs(): void
    {
        $draw = new Draw(['a' => 'b', 'b' => 'c', 'c' => 'a', 'd' => 'e', 'e' => 'f', 'f' => 'd']);

        self::assertCount(2, $draw->cycles());
        self::assertFalse($draw->isSingleCycle());
        self::assertFalse($draw->hasMutualPairs());
    }

    public function testTwoParticipantsGiveToEachOther(): void
    {
        $draw = new Draw(['a' => 'b', 'b' => 'a']);

        self::assertTrue($draw->isSingleCycle());
        self::assertTrue($draw->hasMutualPairs());
    }

    /**
     * @return array<string, string>
     */
    private function loop(int $n): array
    {
        $receivers = [];

        for ($i = 0; $i < $n; ++$i) {
            $receivers['p'.$i] = 'p'.(($i + 1) % $n);
        }

        return $receivers;
    }
}
