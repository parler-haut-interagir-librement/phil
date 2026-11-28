<?php

declare(strict_types=1);

namespace Phil\StoryGraph\Tests\Unit;

use Phil\StoryGraph\Exception\InvalidReading;
use Phil\StoryGraph\Exception\LimitExceeded;
use Phil\StoryGraph\Json\ReadingCodec;
use Phil\StoryGraph\Limits;
use Phil\StoryGraph\Navigator;
use Phil\StoryGraph\Reading;
use Phil\StoryGraph\Step;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReadingCodec::class)]
final class ReadingCodecTest extends TestCase
{
    public function testAReadingEncodesAndDecodesToItself(): void
    {
        $story = Lesson::story();
        $navigator = new Navigator();
        $reading = $navigator->choose($story, $navigator->choose($story, $navigator->start($story), 'read'), 'back');
        $codec = new ReadingCodec();
        $json = $codec->encode($reading);

        self::assertSame(
            '{"version":1,"reading":{"story":"lesson-1","revision":"1","node":"Intro","variables":{"score":1,"readCase":true,"name":""},"visits":[["Intro",2],["Case",1]],"used":[["Case",["back"]]],"turns":2,"history":[["Intro","read","Case"],["Case","back","Intro"]]}}',
            $json,
        );
        self::assertEquals($reading, $codec->decode($json));
    }

    public function testNumericNodeNamesStayTexts(): void
    {
        $codec = new ReadingCodec();
        $reading = new Reading('s', '1', '7', [], ['7' => 1], ['7' => ['go']], 0, [new Step('7', 'go', '7')]);
        $json = $codec->encode($reading);

        self::assertSame('{"version":1,"reading":{"story":"s","revision":"1","node":"7","variables":{},"visits":[["7",1]],"used":[["7",["go"]]],"turns":0,"history":[["7","go","7"]]}}', $json);
        self::assertSame(['7'], $codec->decode($json)->visitedNodes());
        self::assertTrue($codec->decode($json)->hasUsed('7', 'go'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function refusals(): iterable
    {
        $reading = static fn (string $inner): string => '{"version":1,"reading":'.$inner.'}';
        $valid = '"story":"s","revision":"1","node":"A","variables":{},"visits":[],"used":[],"turns":0';

        yield 'not JSON' => ['{', 'The reading is refused: the text is not JSON within 8 levels.'];
        yield 'a scalar' => ['1', 'The reading is refused at "": a reading is an object of "version" and "reading", in that order.'];
        yield 'members in disorder' => ['{"reading":{},"version":1}', 'The reading is refused at "": a reading is an object of "version" and "reading", in that order.'];
        yield 'reading kind' => ['{"version":1,"reading":1}', 'The reading is refused at "": a reading is an object of "version" and "reading", in that order.'];
        yield 'version' => ['{"version":2,"reading":{}}', 'The reading is refused at "/version": only version 1 is read.'];
        yield 'members' => [$reading('{'.$valid.'}'), 'The reading is refused at "/reading": a reading holds "story", "revision", "node", "variables", "visits", "used", "turns" and "history", in that order.'];
        yield 'story kind' => [$reading('{"story":1,"revision":"1","node":"A","variables":{},"visits":[],"used":[],"turns":0,"history":[]}'), 'The reading is refused at "/reading": the story, the revision and the node are texts, the turns an integer.'];
        yield 'revision kind' => [$reading('{"story":"s","revision":1,"node":"A","variables":{},"visits":[],"used":[],"turns":0,"history":[]}'), 'the story, the revision and the node are texts'];
        yield 'node kind' => [$reading('{"story":"s","revision":"1","node":1,"variables":{},"visits":[],"used":[],"turns":0,"history":[]}'), 'the story, the revision and the node are texts'];
        yield 'turns kind' => [$reading('{"story":"s","revision":"1","node":"A","variables":{},"visits":[],"used":[],"turns":"0","history":[]}'), 'the story, the revision and the node are texts'];
        yield 'variables list' => [$reading('{"story":"s","revision":"1","node":"A","variables":[1],"visits":[],"used":[],"turns":0,"history":[]}'), 'The reading is refused at "/reading/variables": the variables are an object.'];
        yield 'variables text' => [$reading('{"story":"s","revision":"1","node":"A","variables":"x","visits":[],"used":[],"turns":0,"history":[]}'), 'the variables are an object'];
        yield 'variable value' => [$reading('{"story":"s","revision":"1","node":"A","variables":{"a":null},"visits":[],"used":[],"turns":0,"history":[]}'), 'The reading is refused at "/reading/variables": a value is an integer, a boolean or a text.'];
        yield 'visits object' => [$reading('{"story":"s","revision":"1","node":"A","variables":{},"visits":{"A":1},"used":[],"turns":0,"history":[]}'), 'The reading is refused at "/reading/visits": a list of pairs is expected.'];
        yield 'visit pair' => [$reading('{"story":"s","revision":"1","node":"A","variables":{},"visits":[["A"]],"used":[],"turns":0,"history":[]}'), 'The reading is refused at "/reading/visits/0": a pair is a list of a node and its value.'];
        yield 'visit node kind' => [$reading('{"story":"s","revision":"1","node":"A","variables":{},"visits":[[1,1]],"used":[],"turns":0,"history":[]}'), 'a pair is a list of a node and its value'];
        yield 'visit pair object' => [$reading('{"story":"s","revision":"1","node":"A","variables":{},"visits":[{"a":"A","b":1}],"used":[],"turns":0,"history":[]}'), 'a pair is a list of a node and its value'];
        yield 'visit count' => [$reading('{"story":"s","revision":"1","node":"A","variables":{},"visits":[["A","1"]],"used":[],"turns":0,"history":[]}'), 'The reading is refused at "/reading/visits/0": a visit is a node not listed before and an integer.'];
        yield 'visit twice' => [$reading('{"story":"s","revision":"1","node":"A","variables":{},"visits":[["A",1],["A",2]],"used":[],"turns":0,"history":[]}'), 'The reading is refused at "/reading/visits/1": a visit is a node not listed before and an integer.'];
        yield 'used choices' => [$reading('{"story":"s","revision":"1","node":"A","variables":{},"visits":[],"used":[["A","go"]],"turns":0,"history":[]}'), 'The reading is refused at "/reading/used/0": the choices used are a node not listed before and a list of choices.'];
        yield 'used object' => [$reading('{"story":"s","revision":"1","node":"A","variables":{},"visits":[],"used":[["A",{"a":"go"}]],"turns":0,"history":[]}'), 'the choices used are a node not listed before and a list of choices'];
        yield 'used twice' => [$reading('{"story":"s","revision":"1","node":"A","variables":{},"visits":[],"used":[["A",["a"]],["A",["b"]]],"turns":0,"history":[]}'), 'The reading is refused at "/reading/used/1": the choices used are a node not listed before'];
        yield 'used choice kind' => [$reading('{"story":"s","revision":"1","node":"A","variables":{},"visits":[],"used":[["A",[1]]],"turns":0,"history":[]}'), 'The reading is refused at "/reading/used/0": a choice is a text.'];
        yield 'history object' => [$reading('{"story":"s","revision":"1","node":"A","variables":{},"visits":[],"used":[],"turns":0,"history":{"a":1}}'), 'The reading is refused at "/reading/history": the history is a list.'];
        yield 'history text' => [$reading('{"story":"s","revision":"1","node":"A","variables":{},"visits":[],"used":[],"turns":0,"history":"x"}'), 'the history is a list'];
        yield 'step short' => [$reading('{"story":"s","revision":"1","node":"A","variables":{},"visits":[],"used":[],"turns":0,"history":[["A","go"]]}'), 'The reading is refused at "/reading/history/0": a step is a list of the node left, the choice and the node entered.'];
        yield 'step object' => [$reading('{"story":"s","revision":"1","node":"A","variables":{},"visits":[],"used":[],"turns":0,"history":[{"a":"A","b":"go","c":"B"}]}'), 'a step is a list'];
        yield 'step kinds 0' => [$reading('{"story":"s","revision":"1","node":"A","variables":{},"visits":[],"used":[],"turns":0,"history":[[1,"go","B"]]}'), 'a step is a list'];
        yield 'step kinds 1' => [$reading('{"story":"s","revision":"1","node":"A","variables":{},"visits":[],"used":[],"turns":0,"history":[["A",1,"B"]]}'), 'a step is a list'];
        yield 'step kinds 2' => [$reading('{"story":"s","revision":"1","node":"A","variables":{},"visits":[],"used":[],"turns":0,"history":[["A","go",1]]}'), 'a step is a list'];
        yield 'step scalar' => [$reading('{"story":"s","revision":"1","node":"A","variables":{},"visits":[],"used":[],"turns":0,"history":[1]}'), 'a step is a list'];
        yield 'model rule' => [$reading('{"story":"s","revision":"1","node":"A","variables":{},"visits":[["A",0]],"used":[],"turns":0,"history":[]}'), 'The reading is refused: the visits of "A" are not a positive count of a node.'];
        yield 'too deep' => [$reading('{"story":"s","revision":"1","node":"A","variables":{},"visits":[],"used":[["A",[[[[1]]]]]],"turns":0,"history":[]}'), 'The reading is refused: the text is not JSON within 8 levels.'];
    }

    #[DataProvider('refusals')]
    public function testRefusals(string $json, string $message): void
    {
        $this->expectException(InvalidReading::class);
        $this->expectExceptionMessageIsOrContains($message);
        new ReadingCodec()->decode($json);
    }

    /**
     * @return iterable<string, array{Limits, string, string}>
     */
    public static function bounds(): iterable
    {
        yield 'bytes' => [new Limits(maxBytes: 1_024), str_pad('{"version":1}', 1_025), 'The bytes of the stored reading exceed the limit of 1024.'];
        yield 'variables' => [new Limits(maxVariables: 1), '{"version":1,"reading":{"story":"s","revision":"1","node":"A","variables":{"a":1,"b":2},"visits":[],"used":[],"turns":0,"history":[]}}', 'The variables of the reading exceed the limit of 1.'];
        yield 'visits' => [new Limits(maxNodes: 1), '{"version":1,"reading":{"story":"s","revision":"1","node":"A","variables":{},"visits":[["A",1],["B",1]],"used":[],"turns":0,"history":[]}}', 'The members of /reading/visits exceed the limit of 1.'];
        yield 'used nodes' => [new Limits(maxNodes: 1), '{"version":1,"reading":{"story":"s","revision":"1","node":"A","variables":{},"visits":[],"used":[["A",["a"]],["B",["a"]]],"turns":0,"history":[]}}', 'The members of /reading/used exceed the limit of 1.'];
        yield 'history' => [new Limits(maxHistory: 1), '{"version":1,"reading":{"story":"s","revision":"1","node":"A","variables":{},"visits":[],"used":[],"turns":0,"history":[["A","go","A"],["A","go","A"]]}}', 'The steps of the history exceed the limit of 1.'];
    }

    #[DataProvider('bounds')]
    public function testBounds(Limits $limits, string $json, string $message): void
    {
        $this->expectException(LimitExceeded::class);
        $this->expectExceptionMessageIsOrContains($message);
        new ReadingCodec($limits)->decode($json);
    }

    public function testTheUsedChoicesOfANodeAreBoundedByTheChoicesLimit(): void
    {
        $json = '{"version":1,"reading":{"story":"s","revision":"1","node":"A","variables":{},"visits":[],"used":[["A",["a","b"]]],"turns":0,"history":[]}}';

        self::assertTrue(new ReadingCodec(new Limits(maxChoices: 2))->decode($json)->hasUsed('A', 'b'));

        $this->expectException(InvalidReading::class);
        new ReadingCodec(new Limits(maxChoices: 1))->decode($json);
    }

    public function testAReadingAtItsBoundsIsDecoded(): void
    {
        $json = '{"version":1,"reading":{"story":"s","revision":"1","node":"A","variables":{"a":1},"visits":[["A",1]],"used":[["A",["a"]]],"turns":0,"history":[["A","a","A"]]}}';
        $limits = new Limits(maxBytes: 1_024, maxNodes: 1, maxVariables: 1, maxHistory: 1);

        self::assertSame(1, new ReadingCodec($limits)->decode(str_pad($json, 1_024))->turns + 1);
    }
}
