<?php

declare(strict_types=1);

namespace Phil\RulesBundle\Tests\Benchmark;

use Phil\Rules\Fact\Facts;
use Phil\RulesBundle\Application\RuleBook;
use Phil\RulesBundle\Tests\Fixtures\InMemoryNamedRules;
use Phil\RulesBundle\Tests\Fixtures\Rules;
use Symfony\Component\Clock\MockClock;

/**
 * The hot path of a catalogue page: a hundred courses, each behind its own named rule of prerequisites — four lessons
 * and a role —, decided for one person. The first bench reads and compiles every rule, as the first page of a request
 * does; the second evaluates them compiled, as the rest of the request does.
 */
final readonly class NamedRuleBench
{
    private const string RULE = '{"version":1,"condition":{"all":[{"any":[{"type":"lesson.completed","operands":{"lesson":"intro"}},{"type":"fact.equals","operands":{"fact":"role","value":"teacher"}}]},{"type":"lesson.completed","operands":{"lesson":"basics"}},{"type":"lesson.completed","operands":{"lesson":"practice"}},{"not":{"type":"lesson.completed","operands":{"lesson":"final"}}}]}}';

    private RuleBook $book;

    private Facts $facts;

    public function __construct()
    {
        $this->book = new RuleBook(new InMemoryNamedRules(), Rules::scopes(), new MockClock('2026-11-28 10:00:00 UTC'));

        foreach (range(1, 100) as $course) {
            $this->book->define('course:'.$course.'/prerequisites', 'course.access', self::RULE);
        }

        $this->facts = Facts::of(['completed_lessons' => ['intro', 'basics', 'practice'], 'role' => 'student']);
    }

    public function benchReadAndCompileAHundredRules(): int
    {
        $this->book->reset();

        return $this->decideAll();
    }

    public function benchEvaluateAHundredCompiledRules(): int
    {
        return $this->decideAll();
    }

    private function decideAll(): int
    {
        $granted = 0;

        foreach (range(1, 100) as $course) {
            $granted += $this->book->passes('course:'.$course.'/prerequisites', $this->facts) ? 1 : 0;
        }

        return $granted;
    }
}
