<?php

declare(strict_types=1);

namespace Phil\TasksBundle\Domain\Model;

use DateTimeImmutable;
use Phil\TasksBundle\Domain\Exception\InvalidTask;
use Phil\TasksBundle\Domain\Identifier;
use Phil\TasksBundle\Domain\ValueObject\ChecklistItem;
use Phil\TasksBundle\Domain\ValueObject\Link;
use Phil\TasksBundle\Domain\ValueObject\Target;

/**
 * A task on a board: its column and its place in it, its title and description, its due date and the rule it repeats
 * by, its assignees — each of whom finishes their own share —, the targets of the application it is linked to, and
 * its checklist. A task shared by several assignees is done when every one of them has finished. Every write is
 * conditional on the revision it was read at.
 */
final class Task
{
    private readonly string $id;

    private readonly string $boardId;

    private string $columnId;

    private int $position = 0;

    private string $title;

    private string $description = '';

    private ?DateTimeImmutable $dueAt = null;

    private ?string $rule = null;

    private ?DateTimeImmutable $repeatFrom = null;

    /** @var array<array-key, ?DateTimeImmutable> the moment each assignee finished, by member: a numeric member is an integer key */
    private array $assignees = [];

    /** @var list<Link> */
    private array $links = [];

    /** @var list<ChecklistItem> */
    private array $items = [];

    private ?string $createdBy;

    private readonly DateTimeImmutable $createdAt;

    private ?DateTimeImmutable $completedAt = null;

    private int $revision = 0;

    public function __construct(string $id, string $boardId, string $columnId, string $title, ?string $createdBy, DateTimeImmutable $createdAt)
    {
        $this->id = Identifier::id($id, 'task');
        $this->boardId = Identifier::id($boardId, 'board');
        $this->columnId = Identifier::id($columnId, 'column');
        $this->title = Identifier::line($title, Identifier::MAX_TITLE_LENGTH, 'title');
        $this->createdBy = null === $createdBy ? null : Identifier::member($createdBy);
        $this->createdAt = Identifier::instant($createdAt);
    }

    /**
     * A task as it was stored.
     *
     * @param array<array-key, ?DateTimeImmutable> $assignees
     * @param list<Link>                           $links
     * @param list<ChecklistItem>                  $items
     */
    public static function restore(
        string $id,
        string $boardId,
        string $columnId,
        int $position,
        string $title,
        string $description,
        ?DateTimeImmutable $dueAt,
        ?string $rule,
        ?DateTimeImmutable $repeatFrom,
        array $assignees,
        array $links,
        array $items,
        ?string $createdBy,
        DateTimeImmutable $createdAt,
        ?DateTimeImmutable $completedAt,
        int $revision,
    ): self {
        $task = new self($id, $boardId, $columnId, $title, $createdBy, $createdAt);
        $task->place($columnId, $position);
        $task->describe($description);
        $task->dueAt = $dueAt instanceof DateTimeImmutable ? Identifier::instant($dueAt) : null;
        $task->repeat($rule, $repeatFrom);

        foreach ($assignees as $member => $finishedAt) {
            $task->assign((string) $member);
            $task->assignees[$member] = null === $finishedAt ? null : Identifier::instant($finishedAt);
        }

        array_map($task->link(...), $links);
        $task->items = self::checkedItems($items);
        $task->completedAt = $completedAt instanceof DateTimeImmutable ? Identifier::instant($completedAt) : null;
        $task->revision = $revision;

        return $task;
    }

    public function id(): string
    {
        return $this->id;
    }

    public function boardId(): string
    {
        return $this->boardId;
    }

    public function columnId(): string
    {
        return $this->columnId;
    }

    /** The place of the task in its column, from 0 at the top. */
    public function position(): int
    {
        return $this->position;
    }

    public function title(): string
    {
        return $this->title;
    }

    public function description(): string
    {
        return $this->description;
    }

    public function dueAt(): ?DateTimeImmutable
    {
        return $this->dueAt;
    }

    /** The RFC 5545 rule the task repeats by, or null when it does not. */
    public function rule(): ?string
    {
        return $this->rule;
    }

    /** The due date the rule counts from: the first occurrence of the series. */
    public function repeatFrom(): ?DateTimeImmutable
    {
        return $this->repeatFrom;
    }

    public function repeats(): bool
    {
        return null !== $this->rule;
    }

    /**
     * The assignees, by member, with the moment each finished their share, or null while they have not. A numeric
     * member is an integer key, as PHP keeps it.
     *
     * @return array<array-key, ?DateTimeImmutable>
     */
    public function assignees(): array
    {
        return $this->assignees;
    }

    public function isAssigned(string $member): bool
    {
        return \array_key_exists($member, $this->assignees);
    }

    /**
     * @return list<Link>
     */
    public function links(): array
    {
        return $this->links;
    }

    /**
     * @return list<ChecklistItem>
     */
    public function items(): array
    {
        return $this->items;
    }

    public function createdBy(): ?string
    {
        return $this->createdBy;
    }

    public function createdAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function completedAt(): ?DateTimeImmutable
    {
        return $this->completedAt;
    }

    public function isCompleted(): bool
    {
        return $this->completedAt instanceof DateTimeImmutable;
    }

    /** The revision the task was read at; every write is conditional on it. */
    public function revision(): int
    {
        return $this->revision;
    }

    /** The write went through: the task is now at the next revision. */
    public function revisionSaved(): void
    {
        ++$this->revision;
    }

    public function retitle(string $title): void
    {
        $this->title = Identifier::line($title, Identifier::MAX_TITLE_LENGTH, 'title');
    }

    public function describe(string $description): void
    {
        $this->description = Identifier::description($description);
    }

    /**
     * Sets the due date, or takes it away when null; a repeating task keeps one.
     */
    public function schedule(?DateTimeImmutable $dueAt): void
    {
        if (!$dueAt instanceof DateTimeImmutable && $this->repeats()) {
            throw InvalidTask::because('A repeating task keeps a due date: stop the repeat first.');
        }

        $this->dueAt = $dueAt instanceof DateTimeImmutable ? Identifier::instant($dueAt) : null;
    }

    /**
     * Repeats the task by an RFC 5545 rule counted from a first due date, or stops the repeat when the rule is null. A
     * repeating task has a due date.
     */
    public function repeat(?string $rule, ?DateTimeImmutable $from): void
    {
        if (null === $rule) {
            $this->rule = null;
            $this->repeatFrom = null;

            return;
        }

        if ('' === $rule || \strlen($rule) > Identifier::MAX_RULE_LENGTH || !$this->dueAt instanceof DateTimeImmutable || !$from instanceof DateTimeImmutable) {
            throw InvalidTask::because(\sprintf('A repeating task has a due date and a rule of 1 to %d bytes.', Identifier::MAX_RULE_LENGTH));
        }

        $this->rule = $rule;
        $this->repeatFrom = Identifier::instant($from);
    }

    /**
     * Puts the task in a column, at a place from 0.
     */
    public function place(string $columnId, int $position): void
    {
        if ($position < 0) {
            throw InvalidTask::because('A place in a column starts at 0.');
        }

        $this->columnId = Identifier::id($columnId, 'column');
        $this->position = $position;
    }

    /**
     * Assigns the member; false when they already were.
     */
    public function assign(string $member): bool
    {
        $member = Identifier::member($member);

        if ($this->isAssigned($member)) {
            return false;
        }

        if (\count($this->assignees) >= Identifier::MAX_ASSIGNEES) {
            throw InvalidTask::because(\sprintf('A task has at most %d assignees.', Identifier::MAX_ASSIGNEES));
        }

        $this->assignees[$member] = null;
        ksort($this->assignees, \SORT_STRING);

        return true;
    }

    /**
     * Takes the member off the task; false when they were not on it.
     */
    public function unassign(string $member): bool
    {
        if (!$this->isAssigned($member)) {
            return false;
        }

        unset($this->assignees[$member]);

        return true;
    }

    /**
     * Saves that the assignee finished their share; false when they already had.
     */
    public function finish(string $member, DateTimeImmutable $at): bool
    {
        if (!$this->isAssigned($member)) {
            throw InvalidTask::because('Only an assignee finishes their share of a task.');
        }

        if (null !== $this->assignees[$member]) {
            return false;
        }

        $this->assignees[$member] = Identifier::instant($at);

        return true;
    }

    /** Whether the task has assignees, and every one of them has finished. */
    public function isFinishedByAll(): bool
    {
        return [] !== $this->assignees && !\in_array(null, $this->assignees, true);
    }

    /** Saves the task as done; the first moment is kept. */
    public function complete(DateTimeImmutable $at): void
    {
        $this->completedAt ??= Identifier::instant($at);
    }

    /** Opens the task again: no assignee has finished their share. */
    public function reopen(): void
    {
        $this->completedAt = null;
        $this->assignees = array_fill_keys(array_keys($this->assignees), null);
    }

    /**
     * Links the task to a target, or gives the link to that target its new label.
     */
    public function link(Link $link): void
    {
        foreach ($this->links as $index => $kept) {
            if ($kept->target->key() === $link->target->key()) {
                $this->links[$index] = $link;

                return;
            }
        }

        if (\count($this->links) >= Identifier::MAX_LINKS) {
            throw InvalidTask::because(\sprintf('A task is linked to %d targets at most.', Identifier::MAX_LINKS));
        }

        $this->links[] = $link;
    }

    /**
     * Takes away the link to the target; false when there was none.
     */
    public function unlink(Target $target): bool
    {
        $links = array_values(array_filter($this->links, static fn (Link $link): bool => $link->target->key() !== $target->key()));
        $changed = \count($links) !== \count($this->links);
        $this->links = $links;

        return $changed;
    }

    /** The link to the target, if the task has one. */
    public function linkTo(Target $target): ?Link
    {
        return array_find($this->links, static fn (Link $link): bool => $link->target->key() === $target->key());
    }

    /**
     * Adds an item at the end of the checklist.
     */
    public function addItem(string $label): void
    {
        $this->items = self::checkedItems([...$this->items, new ChecklistItem($label)]);
    }

    /**
     * Checks the item, by its place from 0, or unchecks it when the moment is null.
     */
    public function checkItem(int $index, ?DateTimeImmutable $at): void
    {
        $items = $this->items;
        array_splice($items, $this->itemIndex($index), 1, [new ChecklistItem($this->items[$index]->label, $at)]);
        $this->items = $items;
    }

    /**
     * Takes away the item, by its place from 0.
     */
    public function removeItem(int $index): void
    {
        $items = $this->items;
        array_splice($items, $this->itemIndex($index), 1);
        $this->items = $items;
    }

    /**
     * Forgets the member: off the task, and no longer its creator. False when the member had no part in it.
     */
    public function forget(string $member): bool
    {
        $changed = $this->unassign($member);

        if ($this->createdBy === $member) {
            $this->createdBy = null;
            $changed = true;
        }

        return $changed;
    }

    /**
     * The next occurrence of a repeating task: the same title, description, rule, assignees, links and checklist, due
     * at the moment given, at the top of a column, nobody finished and nothing checked.
     */
    public function next(string $id, string $columnId, DateTimeImmutable $dueAt, DateTimeImmutable $at): self
    {
        $next = new self($id, $this->boardId, $columnId, $this->title, $this->createdBy, $at);
        $next->description = $this->description;
        $next->dueAt = Identifier::instant($dueAt);
        $next->rule = $this->rule;
        $next->repeatFrom = $this->repeatFrom;
        $next->assignees = array_fill_keys(array_keys($this->assignees), null);
        $next->links = $this->links;
        $next->items = array_map(static fn (ChecklistItem $item): ChecklistItem => new ChecklistItem($item->label), $this->items);

        return $next;
    }

    private function itemIndex(int $index): int
    {
        if (!isset($this->items[$index])) {
            throw InvalidTask::because(\sprintf('The checklist has no item at place %d.', $index));
        }

        return $index;
    }

    /**
     * @param list<ChecklistItem> $items
     *
     * @return list<ChecklistItem>
     */
    private static function checkedItems(array $items): array
    {
        if (\count($items) > Identifier::MAX_ITEMS) {
            throw InvalidTask::because(\sprintf('A checklist has at most %d items.', Identifier::MAX_ITEMS));
        }

        return $items;
    }
}
