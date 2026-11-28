<?php

declare(strict_types=1);

namespace Phil\StoryGraph\Tests\Unit;

use Phil\Rules\Evaluation\Verdict;
use Phil\Rules\Fact\FactSource;
use Phil\Rules\Json\RuleReader;
use Phil\Rules\Operand\Operands;
use Phil\Rules\Operand\OperandSchema;
use Phil\Rules\Type\ConditionType;
use Phil\Rules\Type\ConditionTypes;
use Phil\StoryGraph\Check\Finding;
use Phil\StoryGraph\Check\FindingKind;
use Phil\StoryGraph\Check\GraphChecker;
use Phil\StoryGraph\Check\Report;
use Phil\StoryGraph\Check\Severity;
use Phil\StoryGraph\Choice;
use Phil\StoryGraph\ChoiceOption;
use Phil\StoryGraph\Effect;
use Phil\StoryGraph\Exception\InvalidReading;
use Phil\StoryGraph\Exception\InvalidStory;
use Phil\StoryGraph\Exception\InvalidTwee;
use Phil\StoryGraph\Exception\LimitExceeded;
use Phil\StoryGraph\Json\ReadingCodec;
use Phil\StoryGraph\Json\StoryReader;
use Phil\StoryGraph\Json\StoryWriter;
use Phil\StoryGraph\Limits;
use Phil\StoryGraph\Names;
use Phil\StoryGraph\Navigator;
use Phil\StoryGraph\Node;
use Phil\StoryGraph\NodeKind;
use Phil\StoryGraph\Reading;
use Phil\StoryGraph\Step;
use Phil\StoryGraph\Story;
use Phil\StoryGraph\Twee\TweeReader;
use Phil\StoryGraph\Twee\TweeWriter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The corners the other tests leave open: the order of what is reported, the bounds of every decoder to the level
 * and to the member, the shape of what is written, and the white space and the paths the readers keep or drop.
 */
#[CoversClass(GraphChecker::class)]
#[CoversClass(Report::class)]
#[CoversClass(Navigator::class)]
#[CoversClass(Names::class)]
#[CoversClass(ReadingCodec::class)]
#[CoversClass(StoryReader::class)]
#[CoversClass(StoryWriter::class)]
#[CoversClass(TweeReader::class)]
#[CoversClass(TweeWriter::class)]
#[CoversClass(InvalidReading::class)]
#[CoversClass(InvalidStory::class)]
#[CoversClass(InvalidTwee::class)]
final class EdgeCaseTest extends TestCase
{
    private const string STORY = '{"version":1,"story":%s}';

    /**
     * @param list<Choice> $choices
     */
    private function node(string $id, array $choices = [], NodeKind $kind = NodeKind::Passage): Node
    {
        return new Node($id, $kind, choices: $choices);
    }

    /**
     * A JSON value of `$levels` levels of objects.
     */
    private function nested(int $levels): string
    {
        return str_repeat('{"a":', $levels).'1'.str_repeat('}', $levels);
    }

    /**
     * @return list<list<string>>
     */
    private function cycles(Story $story): array
    {
        return array_map(static fn (Finding $finding): array => $finding->nodes, new GraphChecker()->check($story)->ofKind(FindingKind::Cycle));
    }

    public function testALoopIsOneComponentWhateverTheOrderOfItsNodes(): void
    {
        $story = new Story('s', 'A', [
            $this->node('A', [new Choice('go', 'Go', 'C')]),
            $this->node('B', [new Choice('go', 'Go', 'A')]),
            $this->node('C', [new Choice('go', 'Go', 'B')]),
        ]);

        self::assertSame([['A', 'B', 'C']], $this->cycles($story));
    }

    public function testLoopsAreListedInTheOrderOfTheStoryNotOfTheirDiscovery(): void
    {
        $story = new Story('s', 'S', [
            $this->node('S', [new Choice('go', 'Go', 'T')]),
            $this->node('X', [new Choice('go', 'Go', 'Y')]),
            $this->node('Y', [new Choice('go', 'Go', 'X')]),
            $this->node('T', [new Choice('go', 'Go', 'T')]),
        ]);

        self::assertSame([['X', 'Y'], ['T']], $this->cycles($story));
    }

    public function testAStoryOfOneEndingIsChecked(): void
    {
        $report = new GraphChecker()->check(new Story('s', 'End', [$this->node('End', kind: NodeKind::Ending)]));

        self::assertTrue($report->isClean());
    }

    public function testTheFactsOfAConditionAreReadInTheOrderTheyAreWritten(): void
    {
        $rule = Lesson::rule('{"all": [{"type": "fact.equals", "operands": {"fact": "var.first", "value": 1}}, {"type": "fact.equals", "operands": {"fact": "var.second", "value": 1}}]}');
        $story = new Story('s', 'A', [
            $this->node('A', [new Choice('go', 'Go', 'B', $rule)]),
            $this->node('B', kind: NodeKind::Ending),
        ]);
        $subjects = array_map(static fn (Finding $finding): ?string => $finding->subject, new GraphChecker()->check($story)->ofKind(FindingKind::UnknownVariable));

        self::assertSame(['first', 'second'], $subjects);
    }

    public function testTheReportOrdersErrorsThenWarningsThenNotices(): void
    {
        $notice = new Finding(FindingKind::Cycle, ['n']);
        $warning = new Finding(FindingKind::MayStall, ['w']);
        $error = new Finding(FindingKind::DeadEnd, ['e']);
        $report = new Report([$notice, $warning, $error, new Finding(FindingKind::Cycle, ['n2'])]);

        self::assertSame([$error, $warning, $notice], \array_slice($report->findings, 0, 3));
        self::assertSame('n2', $report->findings[3]->nodes[0]);
        self::assertSame([$notice, $report->findings[3]], $report->of(Severity::Notice));
    }

    public function testOptionsComeInTheOrderOfTheChoicesWhateverAFallbackPrecedes(): void
    {
        $story = new Story('s', 'A', [
            $this->node('A', [
                new Choice('fallback', 'Fallback', 'B', fallback: true),
                new Choice('regular', 'Regular', 'B'),
                new Choice('other', 'Other', 'B', fallback: true),
            ]),
            $this->node('B', kind: NodeKind::Ending),
        ]);
        $navigator = new Navigator();
        $options = $navigator->choices($story, $navigator->start($story));

        self::assertSame(['regular'], array_map(static fn (ChoiceOption $option): string => $option->choice->id, $options));
    }

    public function testTwoChoicesUsedOnOneNodeAreBothRemembered(): void
    {
        $story = new Story('s', 'A', [
            $this->node('A', [new Choice('one', 'One', 'A', once: true), new Choice('two', 'Two', 'A', once: true)]),
        ]);
        $navigator = new Navigator();
        $reading = $navigator->choose($story, $navigator->choose($story, $navigator->start($story), 'one'), 'two');

        self::assertSame(['A' => ['one', 'two']], $reading->used());
    }

    public function testAdoptingKeepsTheOnceChoicesAsAListAndDropsTheUnknownOnes(): void
    {
        $story = Lesson::story('2');
        $old = new Reading('lesson-1', '1', 'Case', [], ['Case' => 1], ['Case' => ['quiz', 'back', 'ghost']]);

        self::assertSame(['Case' => ['back']], new Navigator()->adopt($story, $old)->used());
    }

    public function testTheHistoryKeepsEveryStepUnderTheLimit(): void
    {
        $story = new Story('s', 'A', [$this->node('A', [new Choice('loop', 'Loop', 'A')])], limits: new Limits(maxHistory: 5));
        $navigator = new Navigator();
        $reading = $navigator->choose($story, $navigator->choose($story, $navigator->start($story), 'loop'), 'loop');

        self::assertEquals([new Step('A', 'loop', 'A'), new Step('A', 'loop', 'A')], $reading->history);
    }

    public function testATagIsOneValidUtf8Word(): void
    {
        self::assertTrue(Names::isTag('café'));
        self::assertFalse(Names::isTag("caf\xE9"));
    }

    public function testTheExceptionsCarryNoCode(): void
    {
        self::assertSame(0, InvalidReading::because('x')->getCode());
        self::assertSame(0, InvalidReading::at('/x', 'x')->getCode());
        self::assertSame(0, InvalidStory::because('x')->getCode());
        self::assertSame(0, InvalidStory::at('/x', 'x')->getCode());
        self::assertSame(0, InvalidTwee::because('x')->getCode());
        self::assertSame(0, InvalidTwee::atLine(1, 'x')->getCode());
    }

    public function testTheTextsKeepTheirSlashesAndLetters(): void
    {
        $story = new Story('s', 'A/é', [new Node('A/é', NodeKind::Ending, 'é/')], [], 'é/');
        $json = new StoryWriter()->toJson($story);

        self::assertStringContainsString('"title":"é/"', $json);
        self::assertStringContainsString('"id":"A/é"', $json);
        self::assertStringContainsString('"body":"é/"', $json);
        self::assertStringContainsString('"node":"A/é"', new ReadingCodec()->encode(new Reading('s', '1', 'A/é')));
        self::assertStringContainsString('"start": "A/é"', new TweeWriter()->write($story));
    }

    public function testAnEmptyOperandIsAnObjectInTheJsonAndAListInTheArray(): void
    {
        $types = ConditionTypes::builtIn()->with(new class implements ConditionType {
            public function name(): string
            {
                return 'test.always';
            }

            public function operands(): OperandSchema
            {
                return new OperandSchema();
            }

            public function evaluate(Operands $operands, FactSource $facts): Verdict
            {
                return Verdict::pass('test.always');
            }
        });
        $rule = new RuleReader($types)->fromJson('{"version":1,"condition":{"type":"test.always","operands":{}}}');
        $story = new Story('s', 'A', [$this->node('A', [new Choice('go', 'Go', 'A', $rule)])]);
        $writer = new StoryWriter();

        self::assertStringContainsString('"operands":{}', $writer->toJson($story));
        self::assertStringContainsString('"operands":[]', json_encode($writer->toArray($story), \JSON_THROW_ON_ERROR));
    }

    public function testTheTweeWriterDropsTheWhiteSpaceAtTheEndOfABody(): void
    {
        $story = new Story('s', 'Start', [new Node('Start', NodeKind::Ending, "Text  \n\n")]);

        self::assertStringEndsWith(":: Start\nText\n", new TweeWriter()->write($story));
    }

    public function testEveryDecoderAcceptsItsLastLevelAndRefusesTheNext(): void
    {
        $deep = static fn (int $levels): string => str_repeat('[', $levels).str_repeat(']', $levels);

        try {
            new ReadingCodec()->decode($deep(7));
            self::fail('The levels do not make a reading.');
        } catch (InvalidReading $invalidReading) {
            self::assertStringNotContainsString('not JSON', $invalidReading->getMessage());
        }

        try {
            new ReadingCodec()->decode($deep(8));
            self::fail('Eight levels are too deep.');
        } catch (InvalidReading $invalidReading) {
            self::assertStringContainsString('the text is not JSON within 8 levels', $invalidReading->getMessage());
        }

        $reader = new StoryReader(ConditionTypes::builtIn());

        try {
            $reader->fromJson($deep(63));
            self::fail('The levels do not make a story.');
        } catch (InvalidStory $invalidStory) {
            self::assertStringNotContainsString('not JSON', $invalidStory->getMessage());
        }

        try {
            $reader->fromJson($deep(64));
            self::fail('Sixty-four levels are too deep.');
        } catch (InvalidStory $invalidStory) {
            self::assertStringContainsString('the source is not JSON within 64 levels', $invalidStory->getMessage());
        }
    }

    public function testTheTweeMetadataAndStoryDataAcceptTheirLastLevelAndRefuseTheNext(): void
    {
        $tweeReader = new TweeReader();

        self::assertSame('Start', $tweeReader->read(":: Start {$this->nestedMetadata(3)}\nText", 's')->story->start);

        try {
            $tweeReader->read(":: Start {$this->nestedMetadata(4)}\nText", 's');
            self::fail('Four levels of metadata are too deep.');
        } catch (InvalidTwee $invalidTwee) {
            self::assertSame('The Twee source is refused at line 1: the metadata is not a JSON object.', $invalidTwee->getMessage());
        }

        self::assertSame('Start', $tweeReader->read(":: StoryData\n".$this->nested(7)."\n:: Start\nText", 's')->story->start);

        try {
            $tweeReader->read(":: StoryData\n".$this->nested(8)."\n:: Start\nText", 's');
            self::fail('Eight levels of StoryData are too deep.');
        } catch (InvalidTwee $invalidTwee) {
            self::assertSame('The Twee source is refused at line 1: StoryData is not a JSON object.', $invalidTwee->getMessage());
        }
    }

    private function nestedMetadata(int $levels): string
    {
        return $this->nested($levels);
    }

    public function testTheStoryDataIdentifierWinsOverTheOneGiven(): void
    {
        self::assertSame('from-file', new TweeReader()->read(":: StoryData\n{\"ifid\":\"from-file\"}\n:: Start\nText", 'given')->story->id);
        self::assertSame('given', new TweeReader()->read(":: StoryData\n{}\n:: Start\nText", 'given')->story->id);
    }

    public function testAnEscapedLastCharacterOfAHeaderIsRead(): void
    {
        self::assertSame('Start:', new TweeReader()->read(":: StoryData\n{\"start\":\"Start:\"}\n:: Start\\:\nText", 's')->story->start);
    }

    public function testAHeaderWithoutSpaceAndTagsWithBlanksAreRead(): void
    {
        $story = new TweeReader()->read("::Start [ a  b ]\nText", 's')->story;

        self::assertSame('Start', $story->start);
        self::assertSame(['a', 'b'], $story->startNode()->tags);
    }

    public function testTheWhiteSpaceAroundTitlesBodiesAndLinksIsDropped(): void
    {
        $import = new TweeReader()->read(":: StoryTitle\n  The cave  \n\n:: Start\n\nHello  \n[[ Left | Start ]]\n[[ Right -> Start ]]\n[[ Start <- Back ]]\n[[ Start ]]\n \n", 's');
        $start = $import->story->startNode();

        self::assertSame('The cave', $import->story->title);
        self::assertSame('Hello  ', $start->body);
        self::assertSame('Hello', new TweeReader()->read(":: Start\nHello  \n\n", 's')->story->startNode()->body);
        self::assertSame(['Left', 'Right', 'Back', 'Start'], array_map(static fn (Choice $choice): string => $choice->label, $start->choices));
        self::assertSame(['Start', 'Start', 'Start', 'Start'], array_map(static fn (Choice $choice): string => $choice->target, $start->choices));
        self::assertTrue($import->isComplete());
    }

    public function testTextBeforeTheFirstPassageIsNotedOnlyWhenItSaysSomething(): void
    {
        $import = new TweeReader()->read("   \n\t\n:: Start\nText", 's');

        self::assertTrue($import->isComplete());
    }

    public function testOnlyTheLinesMadeOfLinksLeaveTheBody(): void
    {
        $story = new TweeReader()->read(":: Start\nGo on [[Start]]\n[[Start]] and back\n\u{A0}[[Start]]\n[[Start]]  [[Start]]\nEnd.", 's')->story;

        self::assertSame("Go on Start\nStart and back\nEnd.", $story->startNode()->body);
        self::assertCount(5, $story->startNode()->choices);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function paths(): iterable
    {
        $node = static fn (string $member): string => \sprintf(self::STORY, '{"id":"s","start":"A","nodes":[{"id":"A"'.$member.'}]}');

        yield 'story without id' => [\sprintf(self::STORY, '{"start":"A","nodes":[{"id":"A"}]}'), 'The story is refused at "/story": the member "id" is missing.'];
        yield 'node kind' => [$node(',"kind":1'), 'The story is refused at "/story/nodes/0/kind": a text is expected.'];
        yield 'node id' => [\sprintf(self::STORY, '{"id":"s","start":"A","nodes":[{"id":1}]}'), 'The story is refused at "/story/nodes/0/id": a text is expected.'];
        yield 'choice without id' => [$node(',"choices":[{"label":"Go","target":"A"}]'), 'The story is refused at "/story/nodes/0/choices/0": the member "id" is missing.'];
        yield 'choice locked' => [$node(',"choices":[{"id":"go","label":"Go","target":"A","whenLocked":1}]'), 'The story is refused at "/story/nodes/0/choices/0/whenLocked": a text is expected.'];
        yield 'choice target' => [$node(',"choices":[{"id":"go","label":"Go","target":1}]'), 'The story is refused at "/story/nodes/0/choices/0/target": a text is expected.'];
    }

    #[DataProvider('paths')]
    public function testARefusalNamesTheMemberAtFault(string $json, string $message): void
    {
        try {
            new StoryReader(ConditionTypes::builtIn())->fromJson($json);
            self::fail('The story is refused.');
        } catch (InvalidStory $invalidStory) {
            self::assertSame($message, $invalidStory->getMessage());
        }
    }

    public function testAStoryAtItsLimitsIsReadWithItsEffectsInOrder(): void
    {
        $limits = new Limits(maxNodes: 2, maxChoices: 1, maxEffects: 2, maxTags: 1);
        $json = \sprintf(self::STORY, '{"id":"s","start":"A","variables":{"a":0},"nodes":[{"id":"A","tags":["t"],"effects":[{"add":"a","value":1},{"set":"a","value":5}],"choices":[{"id":"go","label":"Go","target":"B","effects":[{"add":"a","value":1},{"add":"a","value":2}]}]},{"id":"B"}]}');
        $story = new StoryReader(ConditionTypes::builtIn(), $limits)->fromJson($json);
        $start = $story->startNode();

        self::assertCount(2, $start->effects);
        self::assertCount(2, $start->choices[0]->effects);
        self::assertSame([1, 5], array_map(static fn (Effect $effect): int|string|bool => $effect->value, $start->effects));
    }

    public function testTheNodesAreCountedBeforeTheyAreRead(): void
    {
        $json = \sprintf(self::STORY, '{"id":"s","start":"A","nodes":[{"id":"A"},{"id":1}]}');

        $this->expectException(LimitExceeded::class);
        new StoryReader(ConditionTypes::builtIn(), new Limits(maxNodes: 1))->fromJson($json);
    }

    public function testTwoNodesOfAReadingAreBothDecoded(): void
    {
        $json = '{"version":1,"reading":{"story":"s","revision":"1","node":"A","variables":{},"visits":[],"used":[["A",["a"]],["B",["b"]]],"turns":0,"history":[]}}';
        $reading = new ReadingCodec()->decode($json);

        self::assertSame(['A' => ['a'], 'B' => ['b']], $reading->used());
    }
}
