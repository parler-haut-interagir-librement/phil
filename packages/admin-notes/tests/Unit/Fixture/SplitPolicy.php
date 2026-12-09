<?php

declare(strict_types=1);

namespace Phil\AdminNotes\Tests\Unit\Fixture;

use Phil\AdminNotes\Contract\NoteAccessPolicyInterface;
use Phil\AdminNotes\RecordRef;

/**
 * A policy whose three answers are given apart, per member, and may change during a test.
 */
final class SplitPolicy implements NoteAccessPolicyInterface
{
    /**
     * @param list<string> $readers
     * @param list<string> $writers
     * @param list<string> $managers
     */
    public function __construct(
        public array $readers = [],
        public array $writers = [],
        public array $managers = [],
    ) {
    }

    public function mayRead(string $member, RecordRef $record): bool
    {
        return \in_array($member, $this->readers, true);
    }

    public function mayWrite(string $member, RecordRef $record): bool
    {
        return \in_array($member, $this->writers, true);
    }

    public function mayManage(string $member, RecordRef $record): bool
    {
        return \in_array($member, $this->managers, true);
    }
}
