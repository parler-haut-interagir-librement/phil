<?php

declare(strict_types=1);

namespace Phil\StoryGraph\Tests\Unit;

use Phil\StoryGraph\Exception\ChoiceUnavailable;
use Phil\StoryGraph\Exception\InvalidReading;
use Phil\StoryGraph\Names;
use Phil\StoryGraph\Reading;
use Phil\StoryGraph\Step;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Reading::class)]
#[CoversClass(Step::class)]
#[CoversClass(InvalidReading::class)]
#[CoversClass(ChoiceUnavailable::class)]
final class ReadingTest extends TestCase
{
    public function testAReadingKeepsItsState(): void
    {
        $reading = new Reading('s', 'r2', 'B', ['a' => 1], ['A' => 1, '7' => 2, 'B' => 1], ['A' => ['go']], 3, [new Step('A', 'go', 'B')]);

        self::assertSame('s', $reading->storyId);
        self::assertSame('r2', $reading->revision);
        self::assertSame('B', $reading->node);
        self::assertSame(1, $reading->variable('a'));
        self::assertNull($reading->variable('b'));
        self::assertSame(2, $reading->visitsOf('7'));
        self::assertSame(0, $reading->visitsOf('C'));
        self::assertSame(['A', '7', 'B'], $reading->visitedNodes());
        self::assertTrue($reading->hasUsed('A', 'go'));
        self::assertFalse($reading->hasUsed('A', 'other'));
        self::assertFalse($reading->hasUsed('B', 'go'));
        self::assertSame(['A' => ['go']], $reading->used());
        self::assertSame(3, $reading->turns);
        self::assertEquals([new Step('A', 'go', 'B')], $reading->history);
    }

    public function testTheBoundsOfTheTurnsAndVisitsAreAccepted(): void
    {
        $reading = new Reading('s', '1', 'A', [], ['A' => Names::INTEGER_BOUND], [], Names::INTEGER_BOUND);

        self::assertSame(Names::INTEGER_BOUND, $reading->turns);
        self::assertSame(1, new Reading('s', '1', 'A', [], ['A' => 1])->visitsOf('A'));
        self::assertSame(0, new Reading('s', '1', 'A')->turns);
    }

    /**
     * @return iterable<string, array{callable(): mixed, string}>
     */
    public static function refusals(): iterable
    {
        yield 'story' => [static fn (): Reading => new Reading('a b', '1', 'A'), 'the story, its revision or the current node is not an identifier'];
        yield 'revision' => [static fn (): Reading => new Reading('s', '', 'A'), 'the story, its revision or the current node is not an identifier'];
        yield 'node' => [static fn (): Reading => new Reading('s', '1', ''), 'the story, its revision or the current node is not an identifier'];
        yield 'negative turns' => [static fn (): Reading => new Reading('s', '1', 'A', turns: -1), 'the number of choices taken is out of bounds'];
        yield 'huge turns' => [static fn (): Reading => new Reading('s', '1', 'A', turns: Names::INTEGER_BOUND + 1), 'the number of choices taken is out of bounds'];
        yield 'variable name' => [static fn (): Reading => new Reading('s', '1', 'A', ['2' => 1]), 'the variable "2" has no valid name or value'];
        yield 'variable value' => [static fn (): Reading => new Reading('s', '1', 'A', ['a' => Names::INTEGER_BOUND + 1]), 'the variable "a" has no valid name or value'];
        yield 'visit node' => [static fn (): Reading => new Reading('s', '1', 'A', [], ['a|b' => 1]), 'the visits of "a|b" are not a positive count of a node'];
        yield 'zero visits' => [static fn (): Reading => new Reading('s', '1', 'A', [], ['A' => 0]), 'the visits of "A" are not a positive count of a node'];
        yield 'huge visits' => [static fn (): Reading => new Reading('s', '1', 'A', [], ['A' => Names::INTEGER_BOUND + 1]), 'the visits of "A" are not a positive count of a node'];
        yield 'used node' => [static fn (): Reading => new Reading('s', '1', 'A', [], [], ['' => ['go']]), 'the choices taken at "" are not a list of distinct choices'];
        yield 'used empty' => [static fn (): Reading => new Reading('s', '1', 'A', [], [], ['A' => []]), 'the choices taken at "A" are not a list of distinct choices'];
        yield 'used twice' => [static fn (): Reading => new Reading('s', '1', 'A', [], [], ['A' => ['go', 'go']]), 'the choices taken at "A" are not a list of distinct choices'];
        yield 'used choice' => [static fn (): Reading => new Reading('s', '1', 'A', [], [], ['A' => ['1']]), 'a choice taken at "A" is not a choice identifier'];
        yield 'step' => [static fn (): Step => new Step('A', '1', 'B'), 'a step names a node or a choice that is not an identifier'];
        yield 'step from' => [static fn (): Step => new Step('', 'go', 'B'), 'a step names a node or a choice that is not an identifier'];
        yield 'step to' => [static fn (): Step => new Step('A', 'go', ''), 'a step names a node or a choice that is not an identifier'];
    }

    /**
     * @param callable(): mixed $build
     */
    #[DataProvider('refusals')]
    public function testRefusals(callable $build, string $message): void
    {
        $this->expectException(InvalidReading::class);
        $this->expectExceptionMessageIsOrContains('The reading is refused: '.$message.'.');
        $build();
    }

    public function testTheMessagesOfAnUnavailableChoice(): void
    {
        self::assertSame(ChoiceUnavailable::FALLBACK, ChoiceUnavailable::fallback('A', 'go')->reason);
        self::assertSame('The choice "go" of the node "A" is a fallback and another choice is open.', ChoiceUnavailable::fallback('A', 'go')->getMessage());
        self::assertSame('choice.unknown', ChoiceUnavailable::UNKNOWN);
        self::assertSame('choice.locked', ChoiceUnavailable::LOCKED);
        self::assertSame('choice.used', ChoiceUnavailable::USED);
        self::assertSame('choice.fallback', ChoiceUnavailable::FALLBACK);
        self::assertSame('reading.ended', ChoiceUnavailable::ENDED);
        self::assertSame('The reading is refused at "/x": y.', InvalidReading::at('/x', 'y')->getMessage());
    }
}
