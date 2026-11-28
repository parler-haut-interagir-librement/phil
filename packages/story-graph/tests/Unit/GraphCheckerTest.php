<?php

declare(strict_types=1);

namespace Phil\StoryGraph\Tests\Unit;

use Phil\StoryGraph\Check\Finding;
use Phil\StoryGraph\Check\FindingKind;
use Phil\StoryGraph\Check\GraphChecker;
use Phil\StoryGraph\Check\Report;
use Phil\StoryGraph\Check\Severity;
use Phil\StoryGraph\Choice;
use Phil\StoryGraph\Node;
use Phil\StoryGraph\NodeKind;
use Phil\StoryGraph\Story;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(GraphChecker::class)]
#[CoversClass(Report::class)]
#[CoversClass(Finding::class)]
#[CoversClass(FindingKind::class)]
final class GraphCheckerTest extends TestCase
{
    public function testTheLessonHoldsOnlyItsLoopAndItsGatedQuiz(): void
    {
        $report = new GraphChecker()->check(Lesson::story());

        self::assertFalse($report->hasErrors());
        self::assertFalse($report->isClean());
        self::assertSame([
            ['kind' => 'cycle', 'severity' => 'notice', 'nodes' => ['Intro', 'Case'], 'choice' => null, 'subject' => null],
        ], array_map(static fn (Finding $finding): array => $finding->toArray(), $report->findings));
    }

    public function testEachKindIsFound(): void
    {
        $story = new Story('s', 'A', [
            new Node('A', choices: [
                new Choice('dead', 'Dead end', 'Dead'),
                new Choice('trap', 'Trap', 'Trap1'),
                new Choice('stall', 'Stall', 'Stall'),
                new Choice('end', 'End', 'End'),
            ]),
            new Node('Dead'),
            new Node('Trap1', choices: [new Choice('go', 'Go', 'Trap2')]),
            new Node('Trap2', choices: [new Choice('back', 'Back', 'Trap1')]),
            new Node('Stall', choices: [
                new Choice('var', 'Var', 'End', Lesson::rule('{"all": [{"type": "fact.equals", "operands": {"fact": "var.known", "value": 1}}, {"not": {"type": "fact.equals", "operands": {"fact": "var.unknown", "value": 1}}}]}')),
                new Choice('visits', 'Visits', 'End', Lesson::rule('{"any": [{"type": "fact.compare", "operands": {"fact": "visits.Nowhere", "operator": "gte", "value": 1}}, {"type": "fact.compare", "operands": {"fact": "visits.A", "operator": "gte", "value": 1}}, {"type": "fact.equals", "operands": {"fact": "quiz.score", "value": 1}}]}')),
                new Choice('once', 'Once', 'End', once: true),
            ]),
            new Node('Lost', choices: [new Choice('self', 'Self', 'Lost')]),
            new Node('End', NodeKind::Ending),
        ], ['known' => 0]);
        $report = new GraphChecker()->check($story);
        $found = array_map(static fn (Finding $finding): array => [$finding->kind->value, $finding->nodes, $finding->choice, $finding->subject], $report->findings);

        self::assertSame([
            ['dead-end', ['Dead'], null, null],
            ['unknown-variable', ['Stall'], 'var', 'unknown'],
            ['unknown-node', ['Stall'], 'visits', 'Nowhere'],
            ['trap', ['Trap1'], null, null],
            ['trap', ['Trap2'], null, null],
            ['may-stall', ['Stall'], null, null],
            ['unreachable', ['Lost'], null, null],
            ['cycle', ['Trap1', 'Trap2'], null, null],
            ['cycle', ['Lost'], null, null],
        ], $found);
        self::assertTrue($report->hasErrors());
        self::assertCount(3, $report->of(Severity::Error));
        self::assertCount(4, $report->of(Severity::Warning));
        self::assertCount(2, $report->of(Severity::Notice));
        self::assertCount(2, $report->ofKind(FindingKind::Trap));
        self::assertSame([], $report->ofKind(FindingKind::NoEnding));
    }

    public function testAStoryWithoutEndingIsReportedWithoutTraps(): void
    {
        $story = new Story('s', 'A', [new Node('A', choices: [new Choice('loop', 'Loop', 'A')])]);
        $report = new GraphChecker()->check($story);

        self::assertSame(['no-ending', 'cycle'], array_map(static fn (Finding $finding): string => $finding->kind->value, $report->findings));
        self::assertSame(Severity::Warning, $report->findings[0]->severity());
    }

    public function testAnUnreachableEndingAndADeadEndAreNotTraps(): void
    {
        $story = new Story('s', 'A', [
            new Node('A', choices: [new Choice('go', 'Go', 'B')]),
            new Node('B'),
            new Node('C', NodeKind::Ending),
        ]);
        $kinds = array_map(static fn (Finding $finding): array => [$finding->kind->value, $finding->nodes], new GraphChecker()->check($story)->findings);

        self::assertSame([['dead-end', ['B']], ['trap', ['A']], ['unreachable', ['C']]], $kinds);
    }

    public function testAnUnreachableTrapIsOnlyUnreachable(): void
    {
        $story = new Story('s', 'A', [
            new Node('A', choices: [new Choice('go', 'Go', 'Z')]),
            new Node('Loop', choices: [new Choice('self', 'Self', 'Loop')]),
            new Node('Z', NodeKind::Ending),
        ]);

        self::assertSame(
            ['unreachable', 'cycle'],
            array_map(static fn (Finding $finding): string => $finding->kind->value, new GraphChecker()->check($story)->findings),
        );
    }

    public function testCyclesAreFoundInDeepGraphsWithoutRecursion(): void
    {
        $story = Lesson::chain(5_000);
        $report = new GraphChecker()->check($story);
        $cycles = $report->ofKind(FindingKind::Cycle);

        self::assertCount(1, $cycles);
        self::assertCount(4_999, $cycles[0]->nodes);
        self::assertSame('node 1', $cycles[0]->nodes[0]);
        self::assertSame('node 4999', $cycles[0]->nodes[4_998]);
        self::assertFalse($report->hasErrors());
    }

    public function testCyclesAreOrderedByTheirFirstNode(): void
    {
        $story = new Story('s', 'A', [
            new Node('A', choices: [new Choice('c', 'C', 'C'), new Choice('end', 'End', 'E')]),
            new Node('B', choices: [new Choice('a', 'A', 'A'), new Choice('b', 'B', 'B')]),
            new Node('C', choices: [new Choice('d', 'D', 'D')]),
            new Node('D', choices: [new Choice('c', 'C', 'C'), new Choice('end', 'End', 'E')]),
            new Node('E', NodeKind::Ending),
        ]);
        $cycles = new GraphChecker()->check($story)->ofKind(FindingKind::Cycle);

        self::assertSame([['B'], ['C', 'D']], array_map(static fn (Finding $finding): array => $finding->nodes, $cycles));
    }

    public function testTheSeverityOfEachKind(): void
    {
        self::assertSame(Severity::Error, FindingKind::DeadEnd->severity());
        self::assertSame(Severity::Error, FindingKind::UnknownVariable->severity());
        self::assertSame(Severity::Error, FindingKind::UnknownNode->severity());
        self::assertSame(Severity::Warning, FindingKind::Unreachable->severity());
        self::assertSame(Severity::Warning, FindingKind::Trap->severity());
        self::assertSame(Severity::Warning, FindingKind::MayStall->severity());
        self::assertSame(Severity::Warning, FindingKind::NoEnding->severity());
        self::assertSame(Severity::Notice, FindingKind::Cycle->severity());
    }

    public function testAReportSortsBySeverityAndKeepsTheOrderWithin(): void
    {
        $report = new Report([
            new Finding(FindingKind::Cycle, ['A']),
            new Finding(FindingKind::Unreachable, ['B']),
            new Finding(FindingKind::DeadEnd, ['C']),
            new Finding(FindingKind::Trap, ['D']),
            new Finding(FindingKind::UnknownNode, ['E']),
        ]);

        self::assertSame(['C', 'E', 'B', 'D', 'A'], array_map(static fn (Finding $finding): string => $finding->nodes[0], $report->findings));
        self::assertTrue(new Report([])->isClean());
        self::assertFalse(new Report([])->hasErrors());
        self::assertFalse(new Report([new Finding(FindingKind::Cycle)])->hasErrors());
    }
}
