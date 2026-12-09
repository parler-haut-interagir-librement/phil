<?php

declare(strict_types=1);

namespace Phil\TasksBundle\Application;

use DateTimeImmutable;
use DateTimeZone;
use Phil\Recurrence\Exception\InvalidRule;
use Phil\Recurrence\Recurrence;
use Phil\Recurrence\RecurrenceRule;
use Phil\TasksBundle\Domain\Exception\InvalidTask;
use Phil\TasksBundle\Domain\Model\Board;
use Phil\TasksBundle\Domain\Model\Task;

/**
 * The repeats of tasks, by phil/recurrence: a rule read in the board's time zone and written back as RFC 5545 writes
 * it, and the next due date of a task done, counted from the first due date of its series on the board's wall clock.
 *
 * @internal
 */
final class Repeats
{
    private function __construct()
    {
    }

    /**
     * The rule as RFC 5545 writes it.
     *
     * @throws InvalidTask when it is not a rule phil/recurrence reads
     */
    public static function rule(string $rule, Board $board): string
    {
        try {
            return (string) RecurrenceRule::parse($rule, new DateTimeZone($board->timezone()));
        } catch (InvalidRule $invalidRule) {
            throw InvalidTask::because($invalidRule->getMessage());
        }
    }

    /**
     * The next due date of the repeating task, after its due date and after the moment given: the occurrences missed
     * while it was late are skipped. Null when the rule has ended.
     */
    public static function next(Task $task, Board $board, DateTimeImmutable $now): ?DateTimeImmutable
    {
        $rule = $task->rule();
        $from = $task->repeatFrom();
        $due = $task->dueAt();

        if (\in_array(null, [$rule, $from, $due], true)) {
            return null;
        }

        $timezone = new DateTimeZone($board->timezone());
        $next = Recurrence::of($from->setTimezone($timezone), RecurrenceRule::parse($rule, $timezone))->next(max($due, $now));

        return $next?->setTimezone(new DateTimeZone('UTC'));
    }
}
