<?php

declare(strict_types=1);

namespace Phil\StoryGraph\Tests\Unit;

use Phil\StoryGraph\Choice;
use Phil\StoryGraph\Exception\InvalidTwee;
use Phil\StoryGraph\Exception\LimitExceeded;
use Phil\StoryGraph\Limits;
use Phil\StoryGraph\Node;
use Phil\StoryGraph\NodeKind;
use Phil\StoryGraph\Story;
use Phil\StoryGraph\Twee\TweeImport;
use Phil\StoryGraph\Twee\TweeReader;
use Phil\StoryGraph\Twee\TweeWriter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(TweeReader::class)]
#[CoversClass(TweeWriter::class)]
#[CoversClass(TweeImport::class)]
#[CoversClass(InvalidTwee::class)]
final class TweeTest extends TestCase
{
    private const string SOURCE = <<<'TWEE'
        :: StoryTitle
        The cave

        :: StoryData
        {
          "ifid": "D674C58C-DEFA-4F70-B7A2-27742230C0FC",
          "format": "Harlowe",
          "start": "Mouth"
        }

        :: Mouth [dark cold] {"position":"100,100","size":"100,100"}
        You stand at the mouth of a cave. You may [[go in->Inside]] or not.
        \:: not a header
        [[Leave|Outside]] [[Inside<-Enter]]
        [[Inside]]

        :: Inside
        It is dark.
        [[Mouth]]

        :: Outside
        The sun.

        :: Style [stylesheet]
        body { color: black; }
        TWEE;

    public function testASourceIsRead(): void
    {
        $import = new TweeReader()->read(self::SOURCE);
        $story = $import->story;

        self::assertSame('D674C58C-DEFA-4F70-B7A2-27742230C0FC', $story->id);
        self::assertSame('The cave', $story->title);
        self::assertSame('Mouth', $story->start);
        self::assertSame(['Mouth', 'Inside', 'Outside'], array_map(static fn (Node $node): string => $node->id, $story->nodes));

        $mouth = $story->startNode();
        self::assertSame(['dark', 'cold'], $mouth->tags);
        self::assertSame("You stand at the mouth of a cave. You may go in or not.\n:: not a header", $mouth->body);
        self::assertSame(
            [['c1', 'go in', 'Inside'], ['c2', 'Leave', 'Outside'], ['c3', 'Enter', 'Inside'], ['c4', 'Inside', 'Inside']],
            array_map(static fn (Choice $choice): array => [$choice->id, $choice->label, $choice->target], $mouth->choices),
        );
        self::assertSame(NodeKind::Passage, $mouth->kind);
        self::assertSame('It is dark.', $story->node('Inside')?->body);
        self::assertSame(NodeKind::Ending, $story->node('Outside')?->kind);
        self::assertSame(['line 24: the script or stylesheet passage "Style" is left out'], $import->notes);
        self::assertSame(1, $import->noteCount);
        self::assertFalse($import->isComplete());
    }

    public function testWhatIsLeftOutIsNoted(): void
    {
        $source = "stray text\n\n:: Start\n[[Nowhere]] [[Gone->Missing]]\n[[Back][\$x to 1]]\n[[ |Start]]\n[[]]";
        $import = new TweeReader()->read($source, 'story-1');

        self::assertSame('story-1', $import->story->id);
        self::assertNull($import->story->title);
        self::assertSame([
            'line 1: text before the first passage is left out',
            'line 4: the link to "Nowhere" leads to no passage and is left out',
            'line 4: the link to "Missing" leads to no passage and is left out',
            'line 5: the setter of a link is left out',
            'line 5: the link to "Back" leads to no passage and is left out',
            'line 7: the link to "" leads to no passage and is left out',
        ], $import->notes);
        self::assertSame([['c1', 'Start', 'Start']], array_map(static fn (Choice $choice): array => [$choice->id, $choice->label, $choice->target], $import->story->startNode()->choices));
    }

    public function testTheNotesKeptAreBoundedAndAllCounted(): void
    {
        $source = ":: Start\n".str_repeat("[[x]]\n", 150).'[[Start]]';
        $import = new TweeReader()->read($source, 's');

        self::assertCount(TweeImport::NOTES_KEPT, $import->notes);
        self::assertSame(150, $import->noteCount);
        self::assertTrue(new TweeImport($import->story)->isComplete());
    }

    public function testAnEmptyTitleAndRepeatedTagsAreDropped(): void
    {
        $story = new TweeReader()->read(":: StoryTitle\n  \n:: Start [a a b]\n[[Start]]", 's')->story;

        self::assertNull($story->title);
        self::assertSame(['a', 'b'], $story->startNode()->tags);
    }

    public function testCarriageReturnsAndAByteOrderMarkAreRead(): void
    {
        $import = new TweeReader()->read("\u{FEFF}:: Start [a\\ b]\r\nOne\r\nTwo\r[[Start]]\r\n", 's');

        self::assertSame("One\nTwo", $import->story->startNode()->body);
        self::assertSame(['a', 'b'], $import->story->startNode()->tags);
        self::assertTrue($import->isComplete());
    }

    public function testEscapesInHeadersAreRead(): void
    {
        $story = new TweeReader()->read(":: StoryData\n{\"start\": \"The start\"}\n:: The\\ start [a\\:b]\nText", 's')->story;

        self::assertSame('The start', $story->nodes[0]->id);
        self::assertSame(['a:b'], $story->nodes[0]->tags);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function refusals(): iterable
    {
        yield 'not UTF-8' => ["::Start\n\xFF", 'The Twee source is refused: the source is not UTF-8.'];
        yield 'no passage' => ['just text', 'The Twee source is refused: the source holds no story passage.'];
        yield 'only special passages' => [":: StoryTitle\nT", 'The Twee source is refused: the source holds no story passage.'];
        yield 'no start' => [":: Begin\nText", 'The Twee source is refused: StoryData names no start and no passage is named "Start".'];
        yield 'missing start' => [":: StoryData\n{\"ifid\":\"x\",\"start\":\"Nope\"}\n:: Start\nText", 'The Twee source is refused: the start "Nope" is not a passage.'];
        yield 'no identifier' => [":: Start\nText", 'The Twee source is refused: StoryData gives no IFID and no identifier was given.'];
        yield 'twice' => [":: Start\nA\n:: Start\nB", 'The Twee source is refused at line 3: the passage "Start" is named twice.'];
        yield 'bad name' => [":: Start\n:: A|B\n", 'The Twee source is refused at line 2: "A|B" is not a node identifier'];
        yield 'no name' => [":: [tag]\n", 'The Twee source is refused at line 1: the passage has no name.'];
        yield 'open tags' => [":: Start [a b\n", 'The Twee source is refused at line 1: the tag block is not closed.'];
        yield 'lone backslash' => [':: Start\\', 'The Twee source is refused at line 1: the header ends with a lone backslash.'];
        yield 'garbage after tags' => [":: Start [a] x\n", 'The Twee source is refused at line 1: only a metadata object may follow the tags.'];
        yield 'bad metadata' => [":: Start {position}\n", 'The Twee source is refused at line 1: the metadata is not a JSON object.'];
        yield 'scalar metadata' => [":: Start {\"a\":1} 2\n", 'The Twee source is refused at line 1: the metadata is not a JSON object.'];
        yield 'bad story data' => [":: StoryData\n{\n:: Start\n", 'The Twee source is refused at line 1: StoryData is not a JSON object.'];
        yield 'scalar story data' => [":: StoryData\n\"x\"\n:: Start\n", 'The Twee source is refused at line 1: StoryData is not a JSON object.'];
        yield 'story data ifid' => [":: StoryData\n{\"ifid\":1}\n:: Start\n", 'The Twee source is refused at line 1: the IFID and the start of StoryData are texts.'];
        yield 'story data start' => [":: StoryData\n{\"start\":1}\n:: Start\n", 'The Twee source is refused at line 1: the IFID and the start of StoryData are texts.'];
        yield 'long label' => [":: StoryData\n{\"ifid\":\"s\"}\n:: Start\n[[".str_repeat('a', 1_025).'->Start]]', 'The Twee source is refused at line 4: the label of the link to "Start" is empty or longer than 1024 bytes.'];
        yield 'bad tag' => [":: StoryData\n{\"ifid\":\"s\"}\n:: Start [a\x01]\n", 'The Twee source is refused at line 3: The story is refused: the node "Start" holds the tag'];
        yield 'bad identifier' => [":: StoryData\n{\"ifid\":\"not an id\"}\n:: Start\n", 'The Twee source is refused: The story is refused: "not an id" is not a story identifier.'];
    }

    #[DataProvider('refusals')]
    public function testRefusals(string $source, string $message): void
    {
        $this->expectException(InvalidTwee::class);
        $this->expectExceptionMessageIsOrContains($message);
        new TweeReader()->read($source);
    }

    public function testTheBoundsApply(): void
    {
        try {
            new TweeReader(new Limits(maxBytes: 1_024))->read(str_repeat('a', 1_025));
            self::fail('The bytes are bounded.');
        } catch (LimitExceeded $limitExceeded) {
            self::assertSame('The bytes of the Twee source exceed the limit of 1024.', $limitExceeded->getMessage());
        }

        try {
            new TweeReader(new Limits(maxNodes: 1))->read(":: Start\n:: Other\n", 's');
            self::fail('The passages are bounded.');
        } catch (LimitExceeded $limitExceeded) {
            self::assertSame('The passages of the Twee source exceed the limit of 1.', $limitExceeded->getMessage());
        }

        $this->expectException(LimitExceeded::class);
        $this->expectExceptionMessageIsOrContains('The links of the passage at line 2 exceed the limit of 1.');
        new TweeReader(new Limits(maxChoices: 1))->read(":: Start\n[[Start]] [[Start]]", 's');
    }

    public function testASourceAtItsBoundsIsRead(): void
    {
        $source = str_pad(":: Start\n[[Start]]", 1_024);
        $story = new TweeReader(new Limits(maxBytes: 1_024, maxNodes: 1, maxChoices: 1))->read($source, 's')->story;

        self::assertCount(1, $story->startNode()->choices);
    }

    public function testAStoryWritesToTweeAndReadsBack(): void
    {
        $story = new Story('D674C58C-DEFA-4F70-B7A2-27742230C0FC', 'Mouth', [
            new Node('Mouth', body: "At the mouth.\n:: a line that looks like a header", tags: ['dark', 'cold'], choices: [
                new Choice('c1', 'Go in', 'Inside'),
                new Choice('c2', 'Outside', 'Outside'),
            ]),
            new Node('Inside', body: 'Dark.', choices: [new Choice('c1', 'Back -> out', 'Mouth')]),
            new Node('Outside', NodeKind::Ending),
        ], [], 'The cave');
        $twee = new TweeWriter()->write($story);

        self::assertSame(<<<'TWEE'
            :: StoryTitle
            The cave

            :: StoryData
            {
                "ifid": "D674C58C-DEFA-4F70-B7A2-27742230C0FC",
                "start": "Mouth"
            }

            :: Mouth [dark cold]
            At the mouth.
            \:: a line that looks like a header
            [[Go in->Inside]]
            [[Outside]]

            :: Inside
            Dark.
            [[Back -> out->Mouth]]

            :: Outside

            TWEE, $twee);

        $read = new TweeReader()->read($twee)->story;
        self::assertSame($twee, new TweeWriter()->write($read));
        self::assertSame('Back -> out', $read->node('Inside')?->choices[0]->label);
    }

    public function testTheIdentifierIsTheTitleWhenThereIsNone(): void
    {
        self::assertStringStartsWith(":: StoryTitle\ns\n\n", new TweeWriter()->write(new Story('s', 'A', [new Node('A')])));
    }

    /**
     * @return iterable<string, array{Node, string}>
     */
    public static function unwritable(): iterable
    {
        yield 'a link in a body' => [new Node('A', body: 'See [[B]]'), 'The story cannot be written as Twee: the body of the node "A" holds "[[", which Twee reads as a link.'];
        yield 'StoryTitle' => [new Node('StoryTitle'), 'The story cannot be written as Twee: the node "StoryTitle" bears a name or a tag Twee keeps for itself.'];
        yield 'StoryData' => [new Node('StoryData'), 'the node "StoryData" bears a name or a tag Twee keeps for itself'];
        yield 'script' => [new Node('A', tags: ['script']), 'the node "A" bears a name or a tag Twee keeps for itself'];
        yield 'stylesheet' => [new Node('A', tags: ['stylesheet']), 'the node "A" bears a name or a tag Twee keeps for itself'];
        yield 'pipe' => [new Node('A', choices: [new Choice('go', 'a|b', 'A')]), 'the label of the choice "go" of the node "A" holds "|", "[[", "]]" or "][", or white space at an end'];
        yield 'closing brackets' => [new Node('A', choices: [new Choice('go', 'a]]b', 'A')]), 'the label of the choice "go" of the node "A"'];
        yield 'setter brackets' => [new Node('A', choices: [new Choice('go', 'a][b', 'A')]), 'the label of the choice "go" of the node "A"'];
        yield 'opening brackets' => [new Node('A', choices: [new Choice('go', 'a[[b', 'A')]), 'the label of the choice "go" of the node "A"'];
        yield 'leading space' => [new Node('A', choices: [new Choice('go', ' a', 'A')]), 'the label of the choice "go" of the node "A"'];
    }

    #[DataProvider('unwritable')]
    public function testWhatTweeCannotSayIsRefused(Node $node, string $message): void
    {
        $this->expectException(InvalidTwee::class);
        $this->expectExceptionMessageIsOrContains($message);
        new TweeWriter()->write(new Story('s', $node->id, [$node]));
    }

    public function testASingleBracketInALabelIsWritten(): void
    {
        $story = new Story('s', 'A', [new Node('A', choices: [new Choice('go', 'a] [b', 'A')])]);

        self::assertSame('a] [b', new TweeReader()->read(new TweeWriter()->write($story))->story->startNode()->choices[0]->label);
    }
}
