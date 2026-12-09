<?php

declare(strict_types=1);

namespace Phil\AdminNotes\Contract;

use Phil\AdminNotes\RecordRef;

/**
 * Who may read, write and manage the staff notes of a record: the application's roles, voters or relations decide.
 * Personal notes never come here: their author alone reads and changes them.
 *
 * A member who may write or manage is not taken to read: each answer stands alone, and the library asks the one it
 * needs.
 */
interface NoteAccessPolicyInterface
{
    /**
     * Whether the member reads the staff notes of the record.
     */
    public function mayRead(string $member, RecordRef $record): bool;

    /**
     * Whether the member writes a staff note on the record, changes the ones they wrote, and pins or unpins one.
     */
    public function mayWrite(string $member, RecordRef $record): bool;

    /**
     * Whether the member deletes any staff note of the record, whoever wrote it.
     */
    public function mayManage(string $member, RecordRef $record): bool;
}
