<?php

declare(strict_types=1);

namespace Phil\StoryGraph\Tests\Unit;

use Phil\Rules\Json\RuleReader;
use Phil\Rules\Rule;
use Phil\Rules\Type\ConditionTypes;
use Phil\StoryGraph\Choice;
use Phil\StoryGraph\Effect;
use Phil\StoryGraph\Limits;
use Phil\StoryGraph\Node;
use Phil\StoryGraph\NodeKind;
use Phil\StoryGraph\Story;
use Phil\StoryGraph\WhenLocked;

/**
 * The stories the tests share: a short branching lesson with a case to read, a quiz gated by the score, and two
 * graded endings.
 */
final class Lesson
{
    public static function rule(string $condition): Rule
    {
        return new RuleReader(ConditionTypes::builtIn())->fromJson('{"version": 1, "condition": '.$condition.'}');
    }

    public static function story(string $revision = '1', ?Limits $limits = null): Story
    {
        return new Story(
            'lesson-1',
            'Intro',
            [
                new Node('Intro', NodeKind::Passage, 'Welcome.', 'Introduction', ['start'], [
                    new Choice('read', 'Read the case', 'Case', effects: [Effect::set('readCase', true)]),
                    new Choice('quiz', 'Take the quiz', 'Quiz', self::rule('{"type": "fact.equals", "operands": {"fact": "var.readCase", "value": true}}'), whenLocked: WhenLocked::Show),
                ]),
                new Node('Case', NodeKind::Passage, "A case.\nRead it.", choices: [
                    new Choice('back', 'Back to the introduction', 'Intro', once: true),
                    new Choice('quiz', 'Take the quiz', 'Quiz'),
                ], effects: [Effect::add('score', 1)]),
                new Node('Quiz', NodeKind::Passage, 'Which one?', choices: [
                    new Choice('right', 'The right answer', 'Passed', self::rule('{"type": "fact.compare", "operands": {"fact": "var.score", "operator": "gte", "value": 2}}')),
                    new Choice('guess', 'A guess', 'Failed', effects: [Effect::set('name', 'guessed')]),
                ]),
                new Node('Passed', NodeKind::Ending, 'Well done.', outcome: 'passed'),
                new Node('Failed', NodeKind::Ending, 'Try again.', outcome: 'failed'),
            ],
            ['score' => 0, 'readCase' => false, 'name' => ''],
            'A short lesson',
            $revision,
            $limits ?? new Limits(),
        );
    }

    /**
     * A story of `$count` nodes in a chain, each leading to the next and back to the first, the last an ending.
     */
    public static function chain(int $count): Story
    {
        $nodes = [];

        for ($i = 1; $i < $count; ++$i) {
            $nodes[] = new Node('node '.$i, choices: [
                new Choice('next', 'Next', 'node '.($i + 1), effects: [Effect::add('steps', 1)]),
                new Choice('restart', 'Restart', 'node 1'),
            ]);
        }

        $nodes[] = new Node('node '.$count, NodeKind::Ending);

        return new Story('chain', 'node 1', $nodes, ['steps' => 0]);
    }
}
