<?php

declare(strict_types=1);

namespace Phil\StoryGraph\Tests\Unit;

use Phil\Rules\Exception\RulesException;
use Phil\Rules\Limits as RuleLimits;
use Phil\Rules\Type\ConditionTypes;
use Phil\StoryGraph\Exception\InvalidStory;
use Phil\StoryGraph\Exception\LimitExceeded;
use Phil\StoryGraph\Json\StoryReader;
use Phil\StoryGraph\Json\StoryWriter;
use Phil\StoryGraph\Limits;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(StoryReader::class)]
#[CoversClass(StoryWriter::class)]
final class StoryJsonTest extends TestCase
{
    private const string MINIMAL = '{"version":1,"story":{"id":"s","revision":"1","start":"A","nodes":[{"id":"A","kind":"ending"}]}}';

    public function testAStoryWritesAndReadsBackToItself(): void
    {
        $writer = new StoryWriter();
        $story = Lesson::story();
        $json = $writer->toJson($story);
        $read = new StoryReader(ConditionTypes::builtIn())->fromJson($json);

        self::assertSame($json, $writer->toJson($read));
        self::assertSame($writer->fingerprint($story), $writer->fingerprint($read));
        self::assertSame(hash('sha256', $json), $writer->fingerprint($story));
        self::assertEquals($writer->toArray($story), $writer->toArray($read));
        self::assertSame($json, $writer->toJson(new StoryReader(ConditionTypes::builtIn())->fromArray($writer->toArray($story))));
    }

    public function testTheFormLeavesDefaultsOut(): void
    {
        $json = new StoryWriter()->toJson(Lesson::story());

        self::assertStringStartsWith('{"version":1,"story":{"id":"lesson-1","revision":"1","title":"A short lesson","start":"Intro","variables":{"score":0,"readCase":false,"name":""},"nodes":[{"id":"Intro","title":"Introduction","body":"Welcome.","tags":["start"],"choices":[{"id":"read","label":"Read the case","target":"Case","effects":[{"set":"readCase","value":true}]},{"id":"quiz","label":"Take the quiz","target":"Quiz","condition":{"version":1,"condition":{"type":"fact.equals","operands":{"fact":"var.readCase","value":true}}},"whenLocked":"show"}]},{"id":"Case","body":"A case.\nRead it.","effects":[{"add":"score","value":1}],"choices":[{"id":"back","label":"Back to the introduction","target":"Intro","once":true}', $json);
        self::assertStringContainsString('{"id":"Passed","kind":"ending","body":"Well done.","outcome":"passed"}', $json);
        self::assertSame(self::MINIMAL, new StoryWriter()->toJson(new StoryReader(ConditionTypes::builtIn())->fromJson(self::MINIMAL)));
    }

    public function testAFallbackAndAnEmptyOperandKeepTheirShape(): void
    {
        $json = '{"version":1,"story":{"id":"s","revision":"1","start":"A","nodes":[{"id":"A","choices":[{"id":"go","label":"Go","target":"B","condition":{"version":1,"condition":{"type":"fact.present","operands":{"fact":"x"}}},"fallback":true}]},{"id":"B","kind":"ending"}]}}';
        $story = new StoryReader(ConditionTypes::builtIn())->fromJson($json);

        self::assertTrue($story->node('A')?->choice('go')?->fallback);
        self::assertSame($json, new StoryWriter()->toJson($story));
        self::assertIsArray(new StoryWriter()->toArray($story)['story']['nodes']);
    }

    public function testDefaultsAreReadWhenLeftOut(): void
    {
        $story = new StoryReader(ConditionTypes::builtIn())->fromJson('{"version":1,"story":{"id":"s","start":"A","variables":{},"nodes":[{"id":"A","choices":[{"id":"go","label":"Go","target":"A"}]}]}}');

        self::assertSame('1', $story->revision);
        self::assertNull($story->title);
        self::assertSame([], $story->variables);
        self::assertSame('', $story->startNode()->body);
        self::assertFalse($story->startNode()->choices[0]->once);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function refusals(): iterable
    {
        yield 'not JSON' => ['{', 'The story is refused: the source is not JSON within 64 levels.'];
        yield 'a scalar' => ['1', 'The story is refused at "": a story is an object with "version" and "story".'];
        yield 'a list' => ['[1, 2]', 'The story is refused at "": an object is expected.'];
        yield 'unknown member' => ['{"version":1,"story":{},"x":1}', 'The story is refused at "/x": the member is unknown.'];
        yield 'missing story' => ['{"version":1}', 'The story is refused at "": the member "story" is missing.'];
        yield 'missing version' => ['{"story":{}}', 'The story is refused at "": the member "version" is missing.'];
        yield 'version' => ['{"version":2,"story":{}}', 'The story is refused at "/version": only version 1 is read.'];
        yield 'story kind' => ['{"version":1,"story":1}', 'The story is refused at "/story": a story is an object.'];
        yield 'nodes missing' => ['{"version":1,"story":{"id":"s","start":"A"}}', 'The story is refused at "/story": the member "nodes" is missing.'];
        yield 'nodes empty' => ['{"version":1,"story":{"id":"s","start":"A","nodes":[]}}', 'The story is refused at "/story/nodes": the nodes are a list of one node or more.'];
        yield 'nodes object' => ['{"version":1,"story":{"id":"s","start":"A","nodes":{"a":1}}}', 'The story is refused at "/story/nodes": the nodes are a list of one node or more.'];
        yield 'variables list' => ['{"version":1,"story":{"id":"s","start":"A","variables":[1],"nodes":[{"id":"A"}]}}', 'The story is refused at "/story/variables": the variables are an object of names and initial values.'];
        yield 'variables text' => ['{"version":1,"story":{"id":"s","start":"A","variables":"x","nodes":[{"id":"A"}]}}', 'The story is refused at "/story/variables": the variables are an object of names and initial values.'];
        yield 'variable float' => ['{"version":1,"story":{"id":"s","start":"A","variables":{"a":1.5},"nodes":[{"id":"A"}]}}', 'The story is refused at "/story/variables/a": an initial value is an integer, a boolean or a text.'];
        yield 'id kind' => ['{"version":1,"story":{"id":1,"start":"A","nodes":[{"id":"A"}]}}', 'The story is refused at "/story/id": a text is expected.'];
        yield 'start kind' => ['{"version":1,"story":{"id":"s","start":1,"nodes":[{"id":"A"}]}}', 'The story is refused at "/story/start": a text is expected.'];
        yield 'title kind' => ['{"version":1,"story":{"id":"s","start":"A","title":1,"nodes":[{"id":"A"}]}}', 'The story is refused at "/story/title": a text is expected.'];
        yield 'revision kind' => ['{"version":1,"story":{"id":"s","start":"A","revision":1,"nodes":[{"id":"A"}]}}', 'The story is refused at "/story/revision": a text is expected.'];
        yield 'node kind' => ['{"version":1,"story":{"id":"s","start":"A","nodes":[1]}}', 'The story is refused at "/story/nodes/0": a node is an object.'];
        yield 'node member' => ['{"version":1,"story":{"id":"s","start":"A","nodes":[{"id":"A","x":1}]}}', 'The story is refused at "/story/nodes/0/x": the member is unknown.'];
        yield 'node id' => ['{"version":1,"story":{"id":"s","start":"A","nodes":[{"kind":"ending"}]}}', 'The story is refused at "/story/nodes/0": the member "id" is missing.'];
        yield 'node kind value' => ['{"version":1,"story":{"id":"s","start":"A","nodes":[{"id":"A","kind":"page"}]}}', 'The story is refused at "/story/nodes/0/kind": a node is a "passage" or an "ending".'];
        yield 'node body' => ['{"version":1,"story":{"id":"s","start":"A","nodes":[{"id":"A","body":1}]}}', 'The story is refused at "/story/nodes/0/body": a text is expected.'];
        yield 'node title' => ['{"version":1,"story":{"id":"s","start":"A","nodes":[{"id":"A","title":1}]}}', 'The story is refused at "/story/nodes/0/title": a text is expected.'];
        yield 'node outcome' => ['{"version":1,"story":{"id":"s","start":"A","nodes":[{"id":"A","outcome":1}]}}', 'The story is refused at "/story/nodes/0/outcome": a text is expected.'];
        yield 'tags object' => ['{"version":1,"story":{"id":"s","start":"A","nodes":[{"id":"A","tags":{"a":"b"}}]}}', 'The story is refused at "/story/nodes/0/tags": a list is expected.'];
        yield 'tag kind' => ['{"version":1,"story":{"id":"s","start":"A","nodes":[{"id":"A","tags":["a",1]}]}}', 'The story is refused at "/story/nodes/0/tags/1": a text is expected.'];
        yield 'choice kind' => ['{"version":1,"story":{"id":"s","start":"A","nodes":[{"id":"A","choices":[1]}]}}', 'The story is refused at "/story/nodes/0/choices/0": a choice is an object.'];
        yield 'choice member' => ['{"version":1,"story":{"id":"s","start":"A","nodes":[{"id":"A","choices":[{"id":"go","label":"Go","target":"A","sticky":true}]}]}}', 'The story is refused at "/story/nodes/0/choices/0/sticky": the member is unknown.'];
        yield 'choice target' => ['{"version":1,"story":{"id":"s","start":"A","nodes":[{"id":"A","choices":[{"id":"go","label":"Go"}]}]}}', 'The story is refused at "/story/nodes/0/choices/0": the member "target" is missing.'];
        yield 'choice once' => ['{"version":1,"story":{"id":"s","start":"A","nodes":[{"id":"A","choices":[{"id":"go","label":"Go","target":"A","once":1}]}]}}', 'The story is refused at "/story/nodes/0/choices/0/once": a boolean is expected.'];
        yield 'choice fallback' => ['{"version":1,"story":{"id":"s","start":"A","nodes":[{"id":"A","choices":[{"id":"go","label":"Go","target":"A","fallback":"yes"}]}]}}', 'The story is refused at "/story/nodes/0/choices/0/fallback": a boolean is expected.'];
        yield 'choice locked' => ['{"version":1,"story":{"id":"s","start":"A","nodes":[{"id":"A","choices":[{"id":"go","label":"Go","target":"A","whenLocked":"grey"}]}]}}', 'The story is refused at "/story/nodes/0/choices/0/whenLocked": a locked choice is "hide" or "show".'];
        yield 'choice label' => ['{"version":1,"story":{"id":"s","start":"A","nodes":[{"id":"A","choices":[{"id":"go","label":1,"target":"A"}]}]}}', 'The story is refused at "/story/nodes/0/choices/0/label": a text is expected.'];
        yield 'choice id' => ['{"version":1,"story":{"id":"s","start":"A","nodes":[{"id":"A","choices":[{"id":1,"label":"Go","target":"A"}]}]}}', 'The story is refused at "/story/nodes/0/choices/0/id": a text is expected.'];
        yield 'condition kind' => ['{"version":1,"story":{"id":"s","start":"A","nodes":[{"id":"A","choices":[{"id":"go","label":"Go","target":"A","condition":true}]}]}}', 'The story is refused at "/story/nodes/0/choices/0/condition": a condition is a rule object with "version" and "condition".'];
        yield 'condition refused' => ['{"version":1,"story":{"id":"s","start":"A","nodes":[{"id":"A","choices":[{"id":"go","label":"Go","target":"A","condition":{"version":1,"condition":{"type":"php.eval"}}}]}]}}', 'The story is refused at "/story/nodes/0/choices/0/condition": the rule is refused.'];
        yield 'effect kind' => ['{"version":1,"story":{"id":"s","start":"A","nodes":[{"id":"A","effects":[1]}]}}', 'The story is refused at "/story/nodes/0/effects/0": an effect is an object of "set" or "add" and "value".'];
        yield 'effect without value' => ['{"version":1,"story":{"id":"s","start":"A","nodes":[{"id":"A","effects":[{"set":"a","to":1}]}]}}', 'The story is refused at "/story/nodes/0/effects/0": an effect is an object of "set" or "add" and "value".'];
        yield 'effect too many members' => ['{"version":1,"story":{"id":"s","start":"A","nodes":[{"id":"A","effects":[{"set":"a","add":"b","value":1}]}]}}', 'The story is refused at "/story/nodes/0/effects/0": an effect is an object of "set" or "add" and "value".'];
        yield 'effect verb' => ['{"version":1,"story":{"id":"s","start":"A","nodes":[{"id":"A","effects":[{"mul":"a","value":1}]}]}}', 'The story is refused at "/story/nodes/0/effects/0": an effect is an object of "set" or "add" and "value".'];
        yield 'effect value' => ['{"version":1,"story":{"id":"s","start":"A","nodes":[{"id":"A","effects":[{"set":"a","value":null}]}]}}', 'The story is refused at "/story/nodes/0/effects/0/value": a value is an integer, a boolean or a text.'];
        yield 'effect variable' => ['{"version":1,"story":{"id":"s","start":"A","nodes":[{"id":"A","effects":[{"add":1,"value":1}]}]}}', 'The story is refused at "/story/nodes/0/effects/0/add": a text is expected.'];
        yield 'choice effects' => ['{"version":1,"story":{"id":"s","start":"A","nodes":[{"id":"A","choices":[{"id":"go","label":"Go","target":"A","effects":{"a":1}}]}]}}', 'The story is refused at "/story/nodes/0/choices/0/effects": a list is expected.'];
        yield 'model rule' => ['{"version":1,"story":{"id":"s","start":"B","nodes":[{"id":"A"}]}}', 'The story is refused: the story starts at "B", which it does not hold.'];
    }

    #[DataProvider('refusals')]
    public function testRefusals(string $json, string $message): void
    {
        $this->expectException(InvalidStory::class);
        $this->expectExceptionMessageIsOrContains($message);
        new StoryReader(ConditionTypes::builtIn())->fromJson($json);
    }

    public function testARefusedRuleKeepsItsCause(): void
    {
        try {
            new StoryReader(ConditionTypes::builtIn())->fromJson('{"version":1,"story":{"id":"s","start":"A","nodes":[{"id":"A","choices":[{"id":"go","label":"Go","target":"A","condition":{"version":1,"condition":{"type":"php.eval"}}}]}]}}');
            self::fail('The rule is refused.');
        } catch (InvalidStory $invalidStory) {
            self::assertInstanceOf(RulesException::class, $invalidStory->getPrevious());
        }
    }

    public function testTheLimitsOfTheRulesApply(): void
    {
        $this->expectException(InvalidStory::class);
        new StoryReader(ConditionTypes::builtIn(), new Limits(), new RuleLimits(maxNodes: 1))->fromJson('{"version":1,"story":{"id":"s","start":"A","nodes":[{"id":"A","choices":[{"id":"go","label":"Go","target":"A","condition":{"version":1,"condition":{"not":{"type":"fact.present","operands":{"fact":"x"}}}}}]}]}}');
    }

    /**
     * @return iterable<string, array{Limits, string, string}>
     */
    public static function bounds(): iterable
    {
        yield 'bytes' => [new Limits(maxBytes: 1_024), '{"version":1,"story":{"id":"s","start":"A","nodes":[{"id":"A","body":"'.str_repeat('a', 1_024).'"}]}}', 'The bytes of the JSON source exceed the limit of 1024.'];
        yield 'nodes' => [new Limits(maxNodes: 1), '{"version":1,"story":{"id":"s","start":"A","nodes":[{"id":"A"},{"id":"B"}]}}', 'The nodes of the story exceed the limit of 1.'];
        yield 'tags' => [new Limits(maxTags: 1), '{"version":1,"story":{"id":"s","start":"A","nodes":[{"id":"A","tags":["a","b"]}]}}', 'The members of /story/nodes/0/tags exceed the limit of 1.'];
        yield 'choices' => [new Limits(maxChoices: 1), '{"version":1,"story":{"id":"s","start":"A","nodes":[{"id":"A","choices":[{"id":"a","label":"A","target":"A"},{"id":"b","label":"B","target":"A"}]}]}}', 'The members of /story/nodes/0/choices exceed the limit of 1.'];
        yield 'effects' => [new Limits(maxEffects: 1), '{"version":1,"story":{"id":"s","start":"A","variables":{"a":0},"nodes":[{"id":"A","effects":[{"add":"a","value":1},{"add":"a","value":1}]}]}}', 'The members of /story/nodes/0/effects exceed the limit of 1.'];
    }

    #[DataProvider('bounds')]
    public function testBounds(Limits $limits, string $json, string $message): void
    {
        $this->expectException(LimitExceeded::class);
        $this->expectExceptionMessageIsOrContains($message);
        new StoryReader(ConditionTypes::builtIn(), $limits)->fromJson($json);
    }

    public function testASourceAtTheByteLimitIsRead(): void
    {
        $json = self::MINIMAL;
        $limits = new Limits(maxBytes: 1_024);
        $padded = str_pad($json, 1_024, ' ');

        self::assertSame('s', new StoryReader(ConditionTypes::builtIn(), $limits)->fromJson($padded)->id);
    }

    public function testTheStoryKeepsTheLimitsOfTheReader(): void
    {
        $limits = new Limits(maxHistory: 3);

        self::assertSame($limits, new StoryReader(ConditionTypes::builtIn(), $limits)->fromJson(self::MINIMAL)->limits);
    }

    public function testDeepJsonIsRefused(): void
    {
        $this->expectException(InvalidStory::class);
        new StoryReader(ConditionTypes::builtIn())->fromJson(str_repeat('[', 65).str_repeat(']', 65));
    }
}
