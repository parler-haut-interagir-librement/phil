<?php

declare(strict_types=1);

namespace Phil\AdminNotes\Tests\Unit;

use DateTimeImmutable;
use Phil\AdminNotes\InMemoryAdminNotesStore;
use Phil\AdminNotes\Note;
use Phil\AdminNotes\RecordRef;
use Phil\AdminNotes\Scope;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(InMemoryAdminNotesStore::class)]
final class InMemoryAdminNotesStoreTest extends TestCase
{
    private InMemoryAdminNotesStore $store;

    private RecordRef $record;

    protected function setUp(): void
    {
        $this->store = new InMemoryAdminNotesStore();
        $this->record = new RecordRef('member', '7');
    }

    public function testANoteIsSavedFoundReplacedAndDeleted(): void
    {
        $note = $this->note('A', Scope::Staff, 'ada');
        $this->store->save($note);
        self::assertSame($note, $this->store->find('A'));

        $edited = $note->withBody('Edited.', new DateTimeImmutable('2026-12-06'));
        $this->store->save($edited);
        self::assertSame($edited, $this->store->find('A'));
        self::assertSame([$edited], $this->store->notesBy('ada'));

        $this->store->delete('A');
        self::assertNull($this->store->find('A'));
        $this->store->delete('A');
    }

    public function testTheNotesOfARecordAreReadByScopeAndAuthor(): void
    {
        $staffAda = $this->note('A', Scope::Staff, 'ada');
        $staffBob = $this->note('B', Scope::Staff, 'bob')->withPinnedAt(new DateTimeImmutable('2026-12-05'));
        $mineAda = $this->note('C', Scope::Personal, 'ada');
        $mineBob = $this->note('D', Scope::Personal, 'bob')->withPinnedAt(new DateTimeImmutable('2026-12-05'));
        $elsewhere = new Note('E', new RecordRef('member', '8'), Scope::Staff, 'ada', 'Elsewhere.', new DateTimeImmutable('2026-12-05'), new DateTimeImmutable('2026-12-05'));
        $otherType = new Note('F', new RecordRef('order', '7'), Scope::Personal, 'ada', 'Order.', new DateTimeImmutable('2026-12-05'), new DateTimeImmutable('2026-12-05'));

        foreach ([$staffAda, $staffBob, $mineAda, $mineBob, $elsewhere, $otherType] as $note) {
            $this->store->save($note);
        }

        self::assertSame([$staffAda, $staffBob], $this->store->notesOn($this->record, Scope::Staff, null));
        self::assertSame([$staffAda, $staffBob], $this->store->notesOn($this->record, Scope::Staff, 'carol'));
        self::assertSame([$mineAda], $this->store->notesOn($this->record, Scope::Personal, 'ada'));
        self::assertSame([$mineBob], $this->store->notesOn($this->record, Scope::Personal, 'bob'));
        self::assertSame([], $this->store->notesOn($this->record, Scope::Personal, null));

        self::assertSame(['notes' => 2, 'pinned' => 1], $this->store->countOn($this->record, Scope::Staff, null));
        self::assertSame(['notes' => 1, 'pinned' => 0], $this->store->countOn($this->record, Scope::Personal, 'ada'));
        self::assertSame(['notes' => 1, 'pinned' => 1], $this->store->countOn($this->record, Scope::Personal, 'bob'));
        self::assertSame(['notes' => 0, 'pinned' => 0], $this->store->countOn(new RecordRef('member', '9'), Scope::Staff, null));

        self::assertSame([$staffAda, $mineAda, $elsewhere, $otherType], $this->store->notesBy('ada'));
    }

    public function testNotesLastChangedBeforeAMomentAreDeleted(): void
    {
        $old = $this->note('A', Scope::Staff, 'ada', '2025-01-01');
        $oldPinned = $this->note('B', Scope::Staff, 'ada', '2025-01-01')->withPinnedAt(new DateTimeImmutable('2025-01-02'));
        $edge = $this->note('C', Scope::Personal, 'ada', '2026-01-01');
        $recent = $this->note('D', Scope::Staff, 'ada', '2026-06-01');

        foreach ([$old, $oldPinned, $edge, $recent] as $note) {
            $this->store->save($note);
        }

        self::assertSame(1, $this->store->deleteChangedBefore(new DateTimeImmutable('2026-01-01'), true));
        self::assertNull($this->store->find('A'));
        self::assertSame($oldPinned, $this->store->find('B'));
        self::assertSame($edge, $this->store->find('C'));

        self::assertSame(1, $this->store->deleteChangedBefore(new DateTimeImmutable('2026-01-01'), false));
        self::assertNull($this->store->find('B'));

        self::assertSame(1, $this->store->deleteChangedBefore(new DateTimeImmutable('2026-01-01 00:00:01'), false));
        self::assertSame([$recent], $this->store->notesBy('ada'));
    }

    public function testTheNotesOfARecordAreDeleted(): void
    {
        $this->store->save($this->note('A', Scope::Staff, 'ada'));
        $this->store->save($this->note('B', Scope::Personal, 'bob'));

        $kept = new Note('C', new RecordRef('member', '8'), Scope::Staff, 'ada', 'Kept.', new DateTimeImmutable('2026-12-05'), new DateTimeImmutable('2026-12-05'));
        $this->store->save($kept);

        self::assertSame(2, $this->store->deleteOn($this->record));
        self::assertSame([$kept], $this->store->notesBy('ada'));
        self::assertSame(0, $this->store->deleteOn($this->record));
    }

    public function testAnAuthorIsForgotten(): void
    {
        $staff = $this->note('A', Scope::Staff, 'ada');
        $this->store->save($staff);
        $this->store->save($this->note('B', Scope::Personal, 'ada'));

        $other = $this->note('C', Scope::Personal, 'bob');
        $this->store->save($other);
        $bobs = $this->note('D', Scope::Staff, 'bob');
        $this->store->save($bobs);

        self::assertSame(1, $this->store->forgetAuthor('ada'));
        self::assertEquals($staff->withoutAuthor(), $this->store->find('A'));
        self::assertNull($this->store->find('B'));
        self::assertSame($other, $this->store->find('C'));
        self::assertSame($bobs, $this->store->find('D'));
        self::assertSame([], $this->store->notesBy('ada'));
    }

    private function note(string $id, Scope $scope, string $author, string $at = '2026-12-05'): Note
    {
        $moment = new DateTimeImmutable($at);

        return new Note($id, $this->record, $scope, $author, 'Note '.$id, $moment, $moment);
    }
}
