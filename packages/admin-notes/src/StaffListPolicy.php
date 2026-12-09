<?php

declare(strict_types=1);

namespace Phil\AdminNotes;

use Phil\AdminNotes\Contract\NoteAccessPolicyInterface;

/**
 * The simplest policy, for scripts, tests and small sites: the staff named read and write the staff notes of every
 * record; the managers named do the same and delete any of them. Nobody else reads one.
 */
final readonly class StaffListPolicy implements NoteAccessPolicyInterface
{
    /** @var array<string, true> */
    private array $staff;

    /** @var array<string, true> */
    private array $managers;

    /**
     * @param list<string> $staff
     * @param list<string> $managers
     */
    public function __construct(array $staff, array $managers = [])
    {
        $this->managers = array_fill_keys(array_map(Identifier::member(...), $managers), true);
        $this->staff = array_fill_keys(array_map(Identifier::member(...), $staff), true) + $this->managers;
    }

    public function mayRead(string $member, RecordRef $record): bool
    {
        return isset($this->staff[$member]);
    }

    public function mayWrite(string $member, RecordRef $record): bool
    {
        return isset($this->staff[$member]);
    }

    public function mayManage(string $member, RecordRef $record): bool
    {
        return isset($this->managers[$member]);
    }
}
