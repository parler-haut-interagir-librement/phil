<?php

declare(strict_types=1);

namespace Phil\StoryGraph\Tests\Benchmark;

use Phil\Rules\Json\RuleReader;
use Phil\Rules\Type\ConditionTypes;
use Phil\StoryGraph\Check\GraphChecker;
use Phil\StoryGraph\Choice;
use Phil\StoryGraph\Effect;
use Phil\StoryGraph\Json\ReadingCodec;
use Phil\StoryGraph\Json\StoryReader;
use Phil\StoryGraph\Json\StoryWriter;
use Phil\StoryGraph\Navigator;
use Phil\StoryGraph\Node;
use Phil\StoryGraph\NodeKind;
use Phil\StoryGraph\Story;
use Phil\StoryGraph\Twee\TweeReader;
use Phil\StoryGraph\Twee\TweeWriter;

/**
 * The hot paths: a thousand choices taken in a row through gated choices, as a busy lesson serves them, with the
 * reading stored and read back at each step; the check of the largest story the default limits allow — ten thousand
 * nodes and thirty thousand choices —; and reading that story from its JSON form and a two-thousand-passage Twee
 * source.
 */
final readonly class StoryGraphBench
{
    private Story $story;

    private Navigator $navigator;

    private ReadingCodec $codec;

    private GraphChecker $checker;

    private StoryReader $reader;

    private string $json;

    private string $twee;

    public function __construct()
    {
        $gate = new RuleReader(ConditionTypes::builtIn())->fromJson('{"version": 1, "condition": {"all": [{"type": "fact.compare", "operands": {"fact": "var.score", "operator": "gte", "value": 0}}, {"type": "fact.compare", "operands": {"fact": "visits.node-1", "operator": "gte", "value": 1}}]}}');
        $nodes = [];

        for ($i = 1; $i < 10_000; ++$i) {
            $nodes[] = new Node('node-'.$i, body: 'A page of the lesson.', choices: [
                new Choice('next', 'Next', 'node-'.($i + 1), $gate, effects: [Effect::add('score', 1)]),
                new Choice('back', 'Back', 'node-'.max(1, $i - 1), once: true),
                new Choice('start', 'Start again', 'node-1', fallback: true),
            ]);
        }

        $nodes[] = new Node('node-10000', NodeKind::Ending, outcome: 'passed');
        $this->story = new Story('bench', 'node-1', $nodes, ['score' => 0]);
        $this->navigator = new Navigator();
        $this->codec = new ReadingCodec();
        $this->checker = new GraphChecker();
        $this->reader = new StoryReader(ConditionTypes::builtIn());
        $this->json = new StoryWriter()->toJson($this->story);
        $this->twee = new TweeWriter()->write(new Story('bench', 'node-1', \array_slice(
            array_map(
                static fn (Node $node): Node => new Node($node->id, NodeKind::Passage, $node->body, choices: [new Choice('next', 'Next', 'node-1')]),
                $nodes
            ),
            0,
            2_000,
        )));
    }

    public function benchTakeAThousandChoices(): int
    {
        $reading = $this->navigator->start($this->story);

        for ($i = 0; $i < 1_000; ++$i) {
            $reading = $this->codec->decode($this->codec->encode($this->navigator->choose($this->story, $reading, 'next')));
        }

        return $reading->turns;
    }

    public function benchCheckTenThousandNodes(): int
    {
        return \count($this->checker->check($this->story)->findings);
    }

    public function benchReadTenThousandNodesFromJson(): int
    {
        return \count($this->reader->fromJson($this->json)->nodes);
    }

    public function benchReadTwoThousandPassagesFromTwee(): int
    {
        return \count(new TweeReader()->read($this->twee)->story->nodes);
    }
}
