<?php

declare(strict_types=1);

namespace Phil\AdminNotes;

use DateInterval;
use Phil\AdminNotes\Contract\AdminNotesStoreInterface;
use Phil\AdminNotes\Contract\NoteAccessPolicyInterface;
use Phil\AdminNotes\Event\NoteAdded;
use Phil\AdminNotes\Event\NoteDeleted;
use Phil\AdminNotes\Event\NoteEdited;
use Phil\AdminNotes\Event\NotePinned;
use Phil\AdminNotes\Event\NotesExpired;
use Phil\AdminNotes\Event\NotesViewed;
use Phil\AdminNotes\Event\NoteUnpinned;
use Phil\AdminNotes\Exception\InvalidNote;
use Phil\AdminNotes\Exception\NoteAccessDenied;
use Phil\AdminNotes\Exception\NoteLimitReached;
use Phil\AdminNotes\Exception\NoteNotFound;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Uid\Ulid;

/**
 * Internal notes on any record of the application — a member, an order, a group, a request — kept apart from what the
 * person sees: "called on the 3rd, refund promised", "do not refund again", "asked us not to phone".
 *
 * A staff note is read by the staff the access policy lets read the record's notes; a personal note by its author
 * alone, a member's own memo. The author changes their note; the staff who may write pin up to three notes on top of a
 * record; a manager deletes any staff note. Every change, and every read of the staff notes, is dispatched with
 * identifiers only, for an audit log. A retention deletes old notes; a member's notes come out in the export of their
 * data and go with their account.
 *
 * The service holds no state between calls: one instance serves every request of a worker.
 */
final readonly class AdminNotes
{
    /** The most notes one record holds in one scope: every staff note, or one member's personal notes. */
    public const int MAX_NOTES = 500;

    /** The most notes one record shows pinned on top, in one scope. */
    public const int MAX_PINNED = 3;

    /** The most notes one page gives. */
    public const int MAX_PAGE = 100;

    public function __construct(
        private AdminNotesStoreInterface $store,
        private NoteAccessPolicyInterface $policy,
        private ClockInterface $clock,
        private ?EventDispatcherInterface $events = null,
    ) {
    }

    /**
     * Writes a note on the record.
     *
     * @throws NoteAccessDenied when the note is a staff note and the policy does not let the author write one there
     * @throws NoteLimitReached when the record holds `MAX_NOTES` notes of that scope already
     */
    public function add(string $author, RecordRef $record, NoteDraft $draft): Note
    {
        $author = Identifier::member($author);

        if (Scope::Staff === $draft->scope && !$this->policy->mayWrite($author, $record)) {
            throw NoteAccessDenied::create();
        }

        if ($this->store->countOn($record, $draft->scope, $this->owner($draft->scope, $author))['notes'] >= self::MAX_NOTES) {
            throw NoteLimitReached::notes($record->key(), self::MAX_NOTES);
        }

        $now = $this->clock->now();
        $note = new Note(new Ulid(Ulid::generate($now))->toBase32(), $record, $draft->scope, $author, $draft->body, $now, $now);
        $this->store->save($note);
        $this->events?->dispatch(new NoteAdded($note->id, $record->type, $record->id, $note->scope->value, $author));

        return $note;
    }

    /**
     * Replaces the body of a note its author wrote; a staff note only while the policy still lets them write.
     *
     * @throws NoteNotFound     when the member may not read the note
     * @throws NoteAccessDenied when they did not write it, or may no longer write staff notes on its record
     */
    public function edit(string $member, string $note, string $body): Note
    {
        $found = $this->get($member, $note);

        if ($found->author !== $member || !$this->writes($member, $found)) {
            throw NoteAccessDenied::create();
        }

        $edited = $found->withBody(NoteDraft::body($body), $this->clock->now());
        $this->store->save($edited);
        $this->events?->dispatch(new NoteEdited($edited->id, $edited->record->type, $edited->record->id, $edited->scope->value, $member));

        return $edited;
    }

    /**
     * Deletes a note: the author does, while they may write; a manager deletes any staff note.
     *
     * @throws NoteNotFound     when the member may not read the note
     * @throws NoteAccessDenied when they may not delete it
     */
    public function delete(string $member, string $note): void
    {
        $found = $this->get($member, $note);
        $owns = $found->author === $member && $this->writes($member, $found);

        if (!$owns && (Scope::Staff !== $found->scope || !$this->policy->mayManage($member, $found->record))) {
            throw NoteAccessDenied::create();
        }

        $this->store->delete($found->id);
        $this->events?->dispatch(new NoteDeleted($found->id, $found->record->type, $found->record->id, $found->scope->value, $member));
    }

    /**
     * Pins a note on top of its record, where it shows first at every opening. Any staff who may write pins a staff
     * note; the author pins their personal note. Pinning a pinned note changes nothing.
     *
     * @throws NoteNotFound     when the member may not read the note
     * @throws NoteAccessDenied when they may not pin it
     * @throws NoteLimitReached when the record shows `MAX_PINNED` pinned notes of that scope already
     */
    public function pin(string $member, string $note): Note
    {
        $found = $this->pinnable($member, $note);

        if ($found->isPinned()) {
            return $found;
        }

        if ($this->store->countOn($found->record, $found->scope, $this->owner($found->scope, $member))['pinned'] >= self::MAX_PINNED) {
            throw NoteLimitReached::pinned($found->record->key(), self::MAX_PINNED);
        }

        $pinned = $found->withPinnedAt($this->clock->now());
        $this->store->save($pinned);
        $this->events?->dispatch(new NotePinned($pinned->id, $pinned->record->type, $pinned->record->id, $pinned->scope->value, $member));

        return $pinned;
    }

    /**
     * Takes a note off the top of its record; the same members as `pin()` may. Unpinning a note not pinned changes
     * nothing.
     *
     * @throws NoteNotFound     when the member may not read the note
     * @throws NoteAccessDenied when they may not unpin it
     */
    public function unpin(string $member, string $note): Note
    {
        $found = $this->pinnable($member, $note);

        if (!$found->isPinned()) {
            return $found;
        }

        $unpinned = $found->withPinnedAt(null);
        $this->store->save($unpinned);
        $this->events?->dispatch(new NoteUnpinned($unpinned->id, $unpinned->record->type, $unpinned->record->id, $unpinned->scope->value, $member));

        return $unpinned;
    }

    /**
     * A note as the member may read it.
     *
     * @throws NoteNotFound when there is no such note, or the member may not read it
     */
    public function get(string $member, string $note): Note
    {
        $member = Identifier::member($member);
        $found = $this->store->find(Identifier::note($note));

        if (!$found instanceof Note || !$this->reads($member, $found)) {
            throw NoteNotFound::for($note);
        }

        return $found;
    }

    /**
     * The notes of the record the member reads: the staff notes if the policy lets them, and their own personal notes.
     * The first page starts with the pinned notes, last pinned first; then come the others, newest first. A next page
     * starts after the last unpinned note of the one before: pass its identifier as `$after`.
     *
     * Reading staff notes dispatches `NotesViewed`.
     *
     * @return list<Note>
     *
     * @throws InvalidNote when the page size is not 1 to `MAX_PAGE`
     */
    public function notesOn(string $member, RecordRef $record, int $limit = 50, ?string $after = null): array
    {
        $member = Identifier::member($member);

        if ($limit < 1 || $limit > self::MAX_PAGE) {
            throw InvalidNote::because(\sprintf('A page holds 1 to %d notes.', self::MAX_PAGE));
        }

        if (null !== $after) {
            Identifier::note($after);
        }

        $staff = $this->policy->mayRead($member, $record);
        $notes = $this->visibleOn($member, $record, $staff);
        $pinned = array_filter($notes, static fn (Note $note): bool => $note->isPinned());
        $others = array_filter($notes, static fn (Note $note): bool => !$note->isPinned() && (null === $after || $note->id < $after));

        usort($pinned, static fn (Note $a, Note $b): int => [$b->pinnedAt, $b->id] <=> [$a->pinnedAt, $a->id]);
        usort($others, static fn (Note $a, Note $b): int => strcmp($b->id, $a->id));

        if ($staff) {
            $this->events?->dispatch(new NotesViewed($member, $record->type, $record->id));
        }

        return [...null === $after ? $pinned : [], ...\array_slice($others, 0, $limit)];
    }

    /**
     * How many notes of the record the member reads, pinned ones included: for a badge beside the record. Counting
     * dispatches nothing.
     */
    public function count(string $member, RecordRef $record): int
    {
        $member = Identifier::member($member);
        $count = $this->store->countOn($record, Scope::Personal, $member)['notes'];

        if ($this->policy->mayRead($member, $record)) {
            $count += $this->store->countOn($record, Scope::Staff, null)['notes'];
        }

        return $count;
    }

    /**
     * Deletes the notes last changed longer ago than the retention keeps them, pinned ones too unless asked to keep
     * them, and gives back how many. Run it from a scheduled task.
     */
    public function expire(DateInterval $keep, bool $keepPinned = false): int
    {
        $before = $this->clock->now()->sub($keep);
        $count = $this->store->deleteChangedBefore($before, $keepPinned);

        if ($count > 0) {
            $this->events?->dispatch(new NotesExpired($count, $before));
        }

        return $count;
    }

    /**
     * What the library keeps on a member, for the export of their data: every note they wrote, and, when the
     * application names the record that stands for them, the staff notes on it, without the names of the staff who
     * wrote them. Other members' personal notes on that record are theirs, and are left out.
     *
     * @return array{written: list<array<string, ?string>>, about: list<array<string, ?string>>}
     */
    public function exportOf(string $member, ?RecordRef $subject = null): array
    {
        $member = Identifier::member($member);
        $written = $this->sorted($this->store->notesBy($member));
        $about = $subject instanceof RecordRef ? $this->sorted($this->store->notesOn($subject, Scope::Staff, null)) : [];

        return [
            'written' => array_map(static fn (Note $note): array => $note->toArray(), $written),
            'about' => array_map(static fn (Note $note): array => $note->withoutAuthor()->toArray(), $about),
        ];
    }

    /**
     * Deletes the member's personal notes and takes their name off the staff notes they wrote, which stay with the
     * records; gives back how many notes were deleted. Call it when the account is erased.
     */
    public function forgetMember(string $member): int
    {
        return $this->store->forgetAuthor(Identifier::member($member));
    }

    /**
     * Deletes every note of a record, of either scope, and gives back how many. Call it when the record is erased.
     */
    public function forgetRecord(RecordRef $record): int
    {
        return $this->store->deleteOn($record);
    }

    private function reads(string $member, Note $note): bool
    {
        return Scope::Staff === $note->scope ? $this->policy->mayRead($member, $note->record) : $note->author === $member;
    }

    private function writes(string $member, Note $note): bool
    {
        return Scope::Personal === $note->scope || $this->policy->mayWrite($member, $note->record);
    }

    private function pinnable(string $member, string $note): Note
    {
        $found = $this->get($member, $note);

        if (!$this->writes($member, $found)) {
            throw NoteAccessDenied::create();
        }

        return $found;
    }

    /**
     * The author a count or a read keys on: none for staff notes, which belong to the record.
     */
    private function owner(Scope $scope, string $member): ?string
    {
        return Scope::Personal === $scope ? $member : null;
    }

    /**
     * @return list<Note>
     */
    private function visibleOn(string $member, RecordRef $record, bool $staff): array
    {
        $personal = $this->store->notesOn($record, Scope::Personal, $member);

        return $staff ? [...$this->store->notesOn($record, Scope::Staff, null), ...$personal] : $personal;
    }

    /**
     * @param list<Note> $notes
     *
     * @return list<Note>
     */
    private function sorted(array $notes): array
    {
        usort($notes, static fn (Note $a, Note $b): int => strcmp($a->id, $b->id));

        return $notes;
    }
}
