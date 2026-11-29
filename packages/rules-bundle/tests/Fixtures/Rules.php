<?php

declare(strict_types=1);

namespace Phil\RulesBundle\Tests\Fixtures;

use Phil\Rules\Limits;
use Phil\Rules\Type\ConditionTypes;
use Phil\RulesBundle\Application\RuleScopes;

/**
 * The scopes and rules the tests share.
 */
final class Rules
{
    /** Intro completed and the person a student. */
    public const string PREREQUISITES = '{"version": 1, "condition": {"all": [{"type": "lesson.completed", "operands": {"lesson": "intro"}}, {"type": "fact.equals", "operands": {"fact": "role", "value": "student"}}]}}';

    /** Only the role. */
    public const string STUDENTS = '{"version":1,"condition":{"type":"fact.equals","operands":{"fact":"role","value":"student"}}}';

    private function __construct()
    {
    }

    public static function scopes(Limits $limits = new Limits()): RuleScopes
    {
        return new RuleScopes([
            'course.access' => ConditionTypes::builtIn()->with(new LessonCompleted()),
            'commerce.price' => ConditionTypes::builtIn()->with(new CartTotal()),
        ], $limits);
    }
}
