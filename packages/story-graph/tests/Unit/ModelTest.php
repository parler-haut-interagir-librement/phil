<?php

declare(strict_types=1);

namespace Phil\StoryGraph\Tests\Unit;

use Phil\StoryGraph\Choice;
use Phil\StoryGraph\Effect;
use Phil\StoryGraph\EffectKind;
use Phil\StoryGraph\Exception\InvalidLimit;
use Phil\StoryGraph\Exception\InvalidStory;
use Phil\StoryGraph\Exception\LimitExceeded;
use Phil\StoryGraph\Limits;
use Phil\StoryGraph\Names;
use Phil\StoryGraph\Node;
use Phil\StoryGraph\NodeKind;
use Phil\StoryGraph\Story;
use Phil\StoryGraph\WhenLocked;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Story::class)]
#[CoversClass(Node::class)]
#[CoversClass(Choice::class)]
#[CoversClass(Effect::class)]
#[CoversClass(Limits::class)]
#[CoversClass(InvalidStory::class)]
#[CoversClass(InvalidLimit::class)]
#[CoversClass(LimitExceeded::class)]
final class ModelTest extends TestCase
{
    public function testAStoryKeepsWhatItIsGiven(): void
    {
        $story = Lesson::story();

        self::assertSame('lesson-1', $story->id);
        self::assertSame('A short lesson', $story->title);
        self::assertSame('1', $story->revision);
        self::assertSame(['Intro', 'Case', 'Quiz', 'Passed', 'Failed'], array_map(static fn (Node $node): string => $node->id, $story->nodes));
        self::assertSame('Intro', $story->startNode()->id);
        self::assertTrue($story->has('Quiz'));
        self::assertFalse($story->has('Nowhere'));
        self::assertNull($story->node('Nowhere'));
        $intro = $story->node('Intro');
        $passed = $story->node('Passed');
        self::assertInstanceOf(Node::class, $intro);
        self::assertInstanceOf(Node::class, $passed);
        self::assertSame('Introduction', $intro->title);
        self::assertSame(['start'], $intro->tags);
        self::assertSame('passed', $passed->outcome);
        self::assertTrue($passed->isEnding());
        self::assertFalse($intro->isEnding());
        self::assertSame('Case', $intro->choice('read')?->target);
        self::assertSame('quiz', $intro->choice('quiz')?->id);
        self::assertNull($intro->choice('nope'));
    }

    public function testDefaults(): void
    {
        $node = new Node('A');
        $choice = new Choice('go', 'Go', 'A');
        $story = new Story('s', 'A', [$node]);

        self::assertSame(NodeKind::Passage, $node->kind);
        self::assertSame('', $node->body);
        self::assertNull($node->title);
        self::assertSame([], $node->tags);
        self::assertSame([], $node->effects);
        self::assertNull($node->outcome);
        self::assertNull($choice->condition);
        self::assertFalse($choice->once);
        self::assertFalse($choice->fallback);
        self::assertSame(WhenLocked::Hide, $choice->whenLocked);
        self::assertSame([], $choice->effects);
        self::assertSame('1', $story->revision);
        self::assertNull($story->title);
        self::assertSame([], $story->variables);
        self::assertEquals(new Limits(), $story->limits);
    }

    public function testEffects(): void
    {
        self::assertSame(EffectKind::Set, Effect::set('a', 'x')->kind);
        self::assertSame('x', Effect::set('a', 'x')->applyTo('y'));
        self::assertSame(7, Effect::add('a', 2)->applyTo(5));
        self::assertSame(3, Effect::add('a', -2)->applyTo(5));
        self::assertSame(Names::INTEGER_BOUND, Effect::add('a', 10)->applyTo(Names::INTEGER_BOUND - 1));
        self::assertSame(-Names::INTEGER_BOUND, Effect::add('a', -10)->applyTo(-Names::INTEGER_BOUND + 1));
    }

    /**
     * @return iterable<string, array{callable(): mixed, string}>
     */
    public static function refusals(): iterable
    {
        yield 'effect variable' => [static fn (): Effect => Effect::set('2a', 1), '"2a" is not a variable name'];
        yield 'effect value' => [static fn (): Effect => Effect::set('a', str_repeat('x', 1_025)), 'the value given to "a" is out of bounds'];
        yield 'effect add text' => [static fn (): Effect => new Effect(EffectKind::Add, 'a', 'x'), 'the effect adding to "a" adds a string, not an integer'];
        yield 'choice id' => [static fn (): Choice => new Choice('1', 'Go', 'A'), '"1" is not a choice identifier'];
        yield 'choice label' => [static fn (): Choice => new Choice('go', '', 'A'), 'the label of the choice "go" is empty, longer than 1024 bytes or not one line of text'];
        yield 'choice target' => [static fn (): Choice => new Choice('go', 'Go', 'A|B'), 'the choice "go" leads to "A|B", which is not a node identifier'];
        yield 'node id' => [static fn (): Node => new Node(''), '"" is not a node identifier'];
        yield 'node title' => [static fn (): Node => new Node('A', title: ''), 'the title of the node "A" is empty, longer than 1024 bytes or not one line of text'];
        yield 'node body' => [static fn (): Node => new Node('A', body: "\x00"), 'the body of the node "A" is not UTF-8 text'];
        yield 'node tag' => [static fn (): Node => new Node('A', tags: ['a b']), 'the node "A" holds the tag "a b", which is not one word of up to 64 bytes'];
        yield 'node tag twice' => [static fn (): Node => new Node('A', tags: ['a', 'a']), 'the node "A" holds the tag "a" twice'];
        yield 'node choice twice' => [static fn (): Node => new Node('A', choices: [new Choice('go', 'Go', 'A'), new Choice('go', 'Again', 'A')]), 'the node "A" holds the choice "go" twice'];
        yield 'ending with choices' => [static fn (): Node => new Node('A', NodeKind::Ending, choices: [new Choice('go', 'Go', 'A')]), 'the ending "A" holds choices'];
        yield 'passage outcome' => [static fn (): Node => new Node('A', outcome: 'passed'), 'the node "A" names an outcome'];
        yield 'bad outcome' => [static fn (): Node => new Node('A', NodeKind::Ending, outcome: 'not one'), 'the node "A" names an outcome'];
        yield 'story id' => [static fn (): Story => new Story('a b', 'A', [new Node('A')]), '"a b" is not a story identifier'];
        yield 'story revision' => [static fn (): Story => new Story('s', 'A', [new Node('A')], [], null, ''), 'the revision is not 1 to 64 printable ASCII characters without space'];
        yield 'story title' => [static fn (): Story => new Story('s', 'A', [new Node('A')], [], ''), 'the title is empty, longer than 1024 bytes or not one line of text'];
        yield 'variable name' => [static fn (): Story => new Story('s', 'A', [new Node('A')], ['2a' => 1]), '"2a" is not a variable name'];
        yield 'integer key' => [static fn (): Story => new Story('s', 'A', [new Node('A')], [3 => 1]), '"3" is not a variable name'];
        yield 'variable value' => [static fn (): Story => new Story('s', 'A', [new Node('A')], ['a' => Names::INTEGER_BOUND + 1]), 'the initial value of "a" is out of bounds'];
        yield 'node twice' => [static fn (): Story => new Story('s', 'A', [new Node('A'), new Node('A')]), 'the story holds the node "A" twice'];
        yield 'missing start' => [static fn (): Story => new Story('s', 'B', [new Node('A')]), 'the story starts at "B", which it does not hold'];
        yield 'missing target' => [static fn (): Story => new Story('s', 'A', [new Node('A', choices: [new Choice('go', 'Go', 'B')])]), 'the choice "go" of the node "A" leads to "B", which the story does not hold'];
        yield 'undeclared variable' => [static fn (): Story => new Story('s', 'A', [new Node('A', effects: [Effect::set('a', 1)])]), 'an effect of the node "A" changes "a", which the story does not declare'];
        yield 'set of another kind' => [static fn (): Story => new Story('s', 'A', [new Node('A', effects: [Effect::set('a', 'x')])], ['a' => 1]), 'an effect of the node "A" gives the int variable "a" a value of another kind'];
        yield 'add to a boolean' => [static fn (): Story => new Story('s', 'A', [new Node('A', choices: [new Choice('go', 'Go', 'A', effects: [Effect::add('a', 1)])])], ['a' => true]), 'an effect of the choice "go" of the node "A" gives the bool variable "a" a value of another kind'];
    }

    /**
     * @param callable(): mixed $build
     */
    #[DataProvider('refusals')]
    public function testRefusals(callable $build, string $message): void
    {
        $this->expectException(InvalidStory::class);
        $this->expectExceptionMessageIsOrContains($message);
        $build();
    }

    public function testASetOfTheSameKindAndAnAddToAnIntegerAreAccepted(): void
    {
        $story = new Story('s', 'A', [new Node('A', effects: [Effect::set('a', 2), Effect::add('a', 1), Effect::set('b', 'x'), Effect::set('c', false)])], ['a' => 1, 'b' => '', 'c' => true]);

        self::assertCount(4, $story->startNode()->effects);
    }

    /**
     * @return iterable<string, array{callable(): mixed, string}>
     */
    public static function bounds(): iterable
    {
        $limits = new Limits(maxNodes: 2, maxChoices: 1, maxEffects: 1, maxVariables: 1, maxBodyBytes: 3, maxTags: 1);

        yield 'nodes' => [static fn (): Story => new Story('s', 'A', [new Node('A'), new Node('B'), new Node('C')], [], null, '1', $limits), 'The nodes of the story exceed the limit of 2.'];
        yield 'variables' => [static fn (): Story => new Story('s', 'A', [new Node('A')], ['a' => 1, 'b' => 2], null, '1', $limits), 'The variables of the story exceed the limit of 1.'];
        yield 'choices' => [static fn (): Story => new Story('s', 'A', [new Node('A', choices: [new Choice('a', 'A', 'A'), new Choice('b', 'B', 'A')])], [], null, '1', $limits), 'The choices of the node "A" exceed the limit of 1.'];
        yield 'tags' => [static fn (): Story => new Story('s', 'A', [new Node('A', tags: ['a', 'b'])], [], null, '1', $limits), 'The tags of the node "A" exceed the limit of 1.'];
        yield 'body' => [static fn (): Story => new Story('s', 'A', [new Node('A', body: 'abcd')], [], null, '1', $limits), 'The bytes of the body of the node "A" exceed the limit of 3.'];
        yield 'node effects' => [static fn (): Story => new Story('s', 'A', [new Node('A', effects: [Effect::add('a', 1), Effect::add('a', 1)])], ['a' => 0], null, '1', $limits), 'The effects of the node "A" exceed the limit of 1.'];
        yield 'choice effects' => [static fn (): Story => new Story('s', 'A', [new Node('A', choices: [new Choice('go', 'Go', 'A', effects: [Effect::add('a', 1), Effect::add('a', 1)])])], ['a' => 0], null, '1', $limits), 'The effects of the choice "go" of the node "A" exceed the limit of 1.'];
    }

    /**
     * @param callable(): mixed $build
     */
    #[DataProvider('bounds')]
    public function testBounds(callable $build, string $message): void
    {
        $this->expectException(LimitExceeded::class);
        $this->expectExceptionMessageIsOrContains($message);
        $build();
    }

    public function testAStoryAtItsBoundsIsAccepted(): void
    {
        $limits = new Limits(maxNodes: 2, maxChoices: 1, maxEffects: 1, maxVariables: 1, maxBodyBytes: 3, maxTags: 1);
        $story = new Story('s', 'A', [
            new Node('A', body: 'abc', tags: ['t'], choices: [new Choice('go', 'Go', 'B', effects: [Effect::add('a', 1)])], effects: [Effect::add('a', 1)]),
            new Node('B', NodeKind::Ending),
        ], ['a' => 0], null, '1', $limits);

        self::assertCount(2, $story->nodes);
    }

    /**
     * @return iterable<string, array{string, int, int, int}>
     */
    public static function limits(): iterable
    {
        yield 'maxBytes' => ['maxBytes', 1_024, 67_108_864, 0];
        yield 'maxNodes' => ['maxNodes', 1, 100_000, 1];
        yield 'maxChoices' => ['maxChoices', 1, 1_024, 2];
        yield 'maxEffects' => ['maxEffects', 1, 1_024, 3];
        yield 'maxVariables' => ['maxVariables', 1, 4_096, 4];
        yield 'maxBodyBytes' => ['maxBodyBytes', 1, 1_048_576, 5];
        yield 'maxTags' => ['maxTags', 1, 256, 6];
        yield 'maxHistory' => ['maxHistory', 0, 100_000, 7];
    }

    #[DataProvider('limits')]
    public function testEachLimitHasItsRange(string $name, int $minimum, int $maximum, int $position): void
    {
        $build = static function (int $value) use ($position): Limits {
            $arguments = [8_388_608, 10_000, 64, 32, 256, 65_536, 32, 500];
            $arguments[$position] = $value;

            return new Limits(...$arguments);
        };

        $read = static fn (Limits $limits): int => match ($name) {
            'maxBytes' => $limits->maxBytes,
            'maxNodes' => $limits->maxNodes,
            'maxChoices' => $limits->maxChoices,
            'maxEffects' => $limits->maxEffects,
            'maxVariables' => $limits->maxVariables,
            'maxBodyBytes' => $limits->maxBodyBytes,
            'maxTags' => $limits->maxTags,
            default => $limits->maxHistory,
        };

        self::assertSame($minimum, $read($build($minimum)));
        self::assertSame($maximum, $read($build($maximum)));

        foreach ([$minimum - 1, $maximum + 1] as $value) {
            try {
                $build($value);
                self::fail(\sprintf('%s refuses %d.', $name, $value));
            } catch (InvalidLimit $invalidLimit) {
                self::assertSame(\sprintf('The limit "%s" is %d; it lies between %d and %d.', $name, $value, $minimum, $maximum), $invalidLimit->getMessage());
            }
        }
    }

    public function testTheDefaultLimits(): void
    {
        $limits = new Limits();

        self::assertSame(8_388_608, $limits->maxBytes);
        self::assertSame(10_000, $limits->maxNodes);
        self::assertSame(64, $limits->maxChoices);
        self::assertSame(32, $limits->maxEffects);
        self::assertSame(256, $limits->maxVariables);
        self::assertSame(65_536, $limits->maxBodyBytes);
        self::assertSame(32, $limits->maxTags);
        self::assertSame(500, $limits->maxHistory);
    }
}
