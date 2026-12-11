<?php

declare(strict_types=1);

namespace Phil\MindMap\Tests\Unit;

use Phil\MindMap\Exception\InvalidMindMap;
use Phil\MindMap\Exception\UnknownTopic;
use Phil\MindMap\MindMap;
use Phil\MindMap\Topic;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

#[CoversClass(MindMap::class)]
#[CoversClass(UnknownTopic::class)]
#[CoversClass(InvalidMindMap::class)]
final class MindMapTest extends TestCase
{
    public function testTopicsAreFoundByIdInDocumentOrder(): void
    {
        $map = self::plot();

        self::assertSame(['plot', 'act1', 'heist', 'escape', 'act2'], $this->ids($map->topics()));
        self::assertSame(5, $map->count());
        self::assertSame('The heist', $map->topic('heist')?->text);
        self::assertNull($map->topic('nowhere'));
        self::assertTrue($map->has('act2'));
        self::assertFalse($map->has('nowhere'));
    }

    public function testParentsAndDepths(): void
    {
        $map = self::plot();

        self::assertNull($map->parentOf('plot'));
        self::assertSame('act1', $map->parentOf('escape')?->id);
        self::assertSame('plot', $map->parentOf('act2')?->id);
        self::assertSame(0, $map->depthOf('plot'));
        self::assertSame(1, $map->depthOf('act1'));
        self::assertSame(2, $map->depthOf('escape'));
    }

    public function testAnUnknownTopicIsNamed(): void
    {
        try {
            self::plot()->parentOf('nowhere');
            self::fail('The topic was found.');
        } catch (UnknownTopic $unknownTopic) {
            self::assertSame('nowhere', $unknownTopic->id);
            self::assertSame('The mind map has no topic "nowhere".', $unknownTopic->getMessage());
        }
    }

    public function testTheIdsUnderATopicAreWhatAWriterLeases(): void
    {
        $map = self::plot();

        self::assertSame(['act1', 'heist', 'escape'], $map->idsUnder('act1'));
        self::assertSame(['escape'], $map->idsUnder('escape'));
        self::assertSame(['plot', 'act1', 'heist', 'escape', 'act2'], $map->idsUnder('plot'));

        $this->expectException(UnknownTopic::class);
        $map->idsUnder('nowhere');
    }

    public function testAnIdIsNeverTakenTwice(): void
    {
        $this->expectExceptionObject(InvalidMindMap::at('root.children[1].children[0].id', 'the id "a" is already taken by root.children[0]'));

        new MindMap(new Topic('r', 'Root', [new Topic('a', 'A'), new Topic('b', 'B', [new Topic('a', 'Again')])]));
    }

    public function testAMapIsAtMostSixtyFourLevelsDeep(): void
    {
        self::assertSame(63, new MindMap($this->chain(64))->depthOf('t63'));

        $this->expectExceptionObject(InvalidMindMap::at('root'.str_repeat('.children[0]', 64), 'a mind map is at most 64 levels deep'));

        new MindMap($this->chain(65));
    }

    public function testAMapHoldsAtMostTenThousandTopics(): void
    {
        $children = array_map(static fn (int $index): Topic => new Topic('t'.$index, 'Topic'), range(1, 9999));
        self::assertSame(10000, new MindMap(new Topic('r', 'Root', $children))->count());

        $this->expectExceptionObject(InvalidMindMap::because('a mind map holds at most 10000 topics'));

        new MindMap(new Topic('r', 'Root', [...$children, new Topic('one-more', 'Topic')]));
    }

    public function testAFreshIdIsSixteenHexDigitsNoTopicHas(): void
    {
        $map = self::plot();
        $seeded = new Randomizer(new Mt19937(7))->getBytes(8);
        $taken = new MindMap(new Topic(sodium_bin2hex($seeded), 'Root'));

        $id = $taken->freshId(new Randomizer(new Mt19937(7)));

        self::assertMatchesRegularExpression('/^[0-9a-f]{16}$/D', $id);
        self::assertNotSame(sodium_bin2hex($seeded), $id);
        self::assertMatchesRegularExpression('/^[0-9a-f]{16}$/D', $map->freshId());
        self::assertSame(sodium_bin2hex($seeded), $map->freshId(new Randomizer(new Mt19937(7))));
    }

    public function testATopicIsAddedUnderItsParent(): void
    {
        $map = self::plot();

        $last = $map->withTopic('act1', new Topic('twist', 'A twist'));
        self::assertSame(['heist', 'escape', 'twist'], $this->ids($last->topic('act1')->children ?? []));

        $first = $map->withTopic('act1', new Topic('twist', 'A twist'), 0);
        self::assertSame(['twist', 'heist', 'escape'], $this->ids($first->topic('act1')->children ?? []));

        $end = $map->withTopic('act1', new Topic('twist', 'A twist'), 2);
        self::assertSame(['heist', 'escape', 'twist'], $this->ids($end->topic('act1')->children ?? []));

        $subtree = $map->withTopic('escape', new Topic('car', 'The car', [new Topic('keys', 'The keys')]));
        self::assertSame(['escape', 'car', 'keys'], $subtree->idsUnder('escape'));
        self::assertSame(['plot', 'act1', 'heist', 'escape', 'act2'], $this->ids($map->topics()));
    }

    public function testAPositionIsWithinTheChildren(): void
    {
        try {
            self::plot()->withTopic('act1', new Topic('twist', 'A twist'), 3);
            self::fail('The position was accepted.');
        } catch (InvalidMindMap $invalidMindMap) {
            self::assertSame('The mind map is invalid at position: a position is from 0 to 2.', $invalidMindMap->getMessage());
        }

        $this->expectExceptionObject(InvalidMindMap::at('position', 'a position is from 0 to 2'));
        self::plot()->withTopic('act1', new Topic('twist', 'A twist'), -1);
    }

    public function testAnAddedTopicTakesNoIdTaken(): void
    {
        $this->expectExceptionObject(InvalidMindMap::at('root.children[1].children[0].id', 'the id "heist" is already taken by root.children[0].children[0]'));

        self::plot()->withTopic('act2', new Topic('heist', 'Again'));
    }

    public function testAddingUnderAnUnknownParentFails(): void
    {
        $this->expectExceptionObject(new UnknownTopic('nowhere'));

        self::plot()->withTopic('nowhere', new Topic('twist', 'A twist'));
    }

    public function testATopicIsRenamedAndFolded(): void
    {
        $map = self::plot()->withText('escape', 'The getaway')->withFolded('act1', true);

        self::assertSame('The getaway', $map->topic('escape')?->text);
        self::assertTrue($map->topic('act1')?->folded);
        self::assertSame(['plot', 'act1', 'heist', 'escape', 'act2'], $this->ids($map->topics()));
        self::assertFalse($map->withFolded('act1', false)->topic('act1')?->folded);
        self::assertSame('Plot', $map->withText('plot', 'Plot')->root->text);
    }

    public function testATopicMovesWithItsSubtree(): void
    {
        $map = self::plot();

        $moved = $map->moving('act1', 'act2');
        self::assertSame(['plot', 'act2', 'act1', 'heist', 'escape'], $this->ids($moved->topics()));

        $reordered = $map->moving('escape', 'act1', 0);
        self::assertSame(['escape', 'heist'], $this->ids($reordered->topic('act1')->children ?? []));

        $up = $map->moving('heist', 'plot', 1);
        self::assertSame(['act1', 'heist', 'act2'], $this->ids($up->root->children));
    }

    public function testATopicNeverMovesUnderItself(): void
    {
        try {
            self::plot()->moving('act1', 'escape');
            self::fail('The move was accepted.');
        } catch (InvalidMindMap $invalidMindMap) {
            self::assertSame('The mind map is invalid at act1: a topic never moves under itself.', $invalidMindMap->getMessage());
        }

        $this->expectExceptionObject(InvalidMindMap::at('act1', 'a topic never moves under itself'));
        self::plot()->moving('act1', 'act1');
    }

    public function testMovingNamesAnUnknownTopicOrParent(): void
    {
        try {
            self::plot()->moving('nowhere', 'act1');
            self::fail('The move was accepted.');
        } catch (UnknownTopic $unknownTopic) {
            self::assertSame('nowhere', $unknownTopic->id);
        }

        try {
            self::plot()->moving('plot', 'elsewhere');
            self::fail('The move was accepted.');
        } catch (UnknownTopic $unknownTopic) {
            self::assertSame('elsewhere', $unknownTopic->id);
        }

        $this->expectExceptionObject(new UnknownTopic('elsewhere'));
        self::plot()->moving('act1', 'elsewhere');
    }

    public function testTheRootNeverMovesSinceEveryTopicIsUnderIt(): void
    {
        $this->expectExceptionObject(InvalidMindMap::at('plot', 'a topic never moves under itself'));

        self::plot()->moving('plot', 'act2');
    }

    public function testATopicIsRemovedWithItsSubtree(): void
    {
        $map = self::plot()->withoutTopic('act1');

        self::assertSame(['plot', 'act2'], $this->ids($map->topics()));
        self::assertSame(['act2'], $this->ids($map->root->children));
        self::assertSame(['plot', 'act1', 'heist', 'act2'], $this->ids(self::plot()->withoutTopic('escape')->topics()));
    }

    public function testTheRootIsNeverRemoved(): void
    {
        $this->expectExceptionObject(InvalidMindMap::at('plot', 'the root is never removed'));

        self::plot()->withoutTopic('plot');
    }

    public static function plot(): MindMap
    {
        return new MindMap(new Topic('plot', 'The plot', [
            new Topic('act1', 'Act 1', [new Topic('heist', 'The heist'), new Topic('escape', 'The escape')]),
            new Topic('act2', 'Act 2'),
        ]));
    }

    /**
     * @param list<Topic> $topics
     *
     * @return list<string>
     */
    private function ids(array $topics): array
    {
        return array_map(static fn (Topic $topic): string => $topic->id, $topics);
    }

    /**
     * A topic with one child, which has one child, and so on: `$levels` topics in all.
     */
    private function chain(int $levels): Topic
    {
        $topic = new Topic('t'.($levels - 1), 'Level');

        for ($level = $levels - 2; $level >= 0; --$level) {
            $topic = new Topic('t'.$level, 'Level', [$topic]);
        }

        return $topic;
    }
}
