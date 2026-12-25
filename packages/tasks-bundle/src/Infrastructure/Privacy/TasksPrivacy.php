<?php

declare(strict_types=1);

namespace Phil\TasksBundle\Infrastructure\Privacy;

use Override;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use Phil\PrivacyBundle\Domain\Subject\ModuleName;
use Phil\TasksBundle\Application\TaskMaintenance;
use Phil\TasksBundle\Domain\Exception\InvalidTask;
use Phil\TasksBundle\Domain\Model\Board;
use Phil\TasksBundle\Domain\Model\Task;
use Phil\TasksBundle\Infrastructure\Doctrine\TaskTables;

/**
 * The tasks' part of an access or erasure request, the data subject being the member: the export gives the boards they
 * created and the tasks they created or are assigned to, without the other assignees; the erasure takes them off both,
 * which stay with their team. A subject that cannot be a member has nothing here. Run twice, it reports the same.
 */
final readonly class TasksPrivacy implements PersonalDataExporter, PersonalDataEraser
{
    public const string MODULE = 'tasks';

    public function __construct(
        private TaskMaintenance $maintenance,
    ) {
    }

    #[Override]
    public function module(): ModuleName
    {
        return ModuleName::fromString(self::MODULE);
    }

    #[Override]
    public function export(DataSubject $subject): array
    {
        $member = $subject->value;

        try {
            $data = $this->maintenance->export($member);
        } catch (InvalidTask) {
            return [];
        }

        return array_filter([
            'boards' => array_map(static fn (Board $board): array => [
                'team' => $board->team(),
                'name' => $board->name(),
                'created_at' => $board->createdAt()->format(\DATE_ATOM),
            ], $data['boards']),
            'tasks' => array_map(static fn (Task $task): array => [
                'title' => $task->title(),
                'description' => $task->description(),
                'due_at' => $task->dueAt()?->format(\DATE_ATOM),
                'created_by_you' => $member === $task->createdBy(),
                'assigned_to_you' => $task->isAssigned($member),
                'finished_at' => ($task->assignees()[$member] ?? null)?->format(\DATE_ATOM),
                'created_at' => $task->createdAt()->format(\DATE_ATOM),
            ], $data['tasks']),
        ], static fn (array $rows): bool => [] !== $rows);
    }

    #[Override]
    public function erase(DataSubject $subject): ErasureReport
    {
        try {
            $this->maintenance->forget($subject->value);
        } catch (InvalidTask) {
            // Not a member identifier: the bundle never kept anything under it.
        }

        return ErasureReport::of(self::MODULE, [
            TaskTables::BOARDS.'.created_by' => ErasureEffect::Redacted,
            TaskTables::TASKS.'.created_by' => ErasureEffect::Redacted,
            TaskTables::ASSIGNEES => ErasureEffect::Deleted,
        ]);
    }
}
