<?php

declare(strict_types=1);

namespace Phil\AdminNotes\Tests\Unit;

use DateInterval;
use DateTimeImmutable;
use Phil\AdminNotes\AdminNotes;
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
use Phil\AdminNotes\InMemoryAdminNotesStore;
use Phil\AdminNotes\Note;
use Phil\AdminNotes\NoteDraft;
use Phil\AdminNotes\RecordRef;
use Phil\AdminNotes\Scope;
use Phil\AdminNotes\Tests\Unit\Fixture\RecordingDispatcher;
use Phil\AdminNotes\Tests\Unit\Fixture\SplitPolicy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Uid\Ulid;

#[CoversClass(AdminNotes::class)]
#[CoversClass(NoteAccessDenied::class)]
#[CoversClass(NoteLimitReached::class)]
#[CoversClass(NoteNotFound::class)]
#[CoversClass(InvalidNote::class)]
final class AdminNotesTest extends TestCase
{
    private MockClock $clock;

    private InMemoryAdminNotesStore $store;

    private RecordingDispatcher $events;

    private SplitPolicy $policy;

    private AdminNotes $notes;

    private RecordRef $member;

    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-12-05 10:00:00', 'UTC');
        $this->store = new InMemoryAdminNotesStore();
        $this->events = new RecordingDispatcher();
        $this->policy = new SplitPolicy(['ada', 'bob', 'boss', 'reader'], ['ada', 'bob', 'boss'], ['boss']);
        $this->notes = new AdminNotes($this->store, $this->policy, $this->clock, $this->events);
        $this->member = new RecordRef('member', 'm-42');
    }

    public function testStaffWritesANoteOnARecord(): void
    {
        $note = $this->notes->add('ada', $this->member, new NoteDraft('Called on the 3rd, refund promised.'));

        self::assertSame(26, \strlen($note->id));
        self::assertSame('2026-12-05 10:00:00', new Ulid($note->id)->getDateTime()->format('Y-m-d H:i:s'));
        self::assertTrue($note->record->equals($this->member));
        self::assertSame(Scope::Staff, $note->scope);
        self::assertSame('ada', $note->author);
        self::assertSame('Called on the 3rd, refund promised.', $note->body);
        self::assertEquals($this->clock->now(), $note->createdAt);
        self::assertEquals($this->clock->now(), $note->updatedAt);
        self::assertFalse($note->isPinned());
        self::assertSame($note, $this->store->find($note->id));
        self::assertEquals([new NoteAdded($note->id, 'member', 'm-42', 'staff', 'ada')], $this->events->events);
    }

    public function testOnlyStaffWhoMayWriteWritesAStaffNote(): void
    {
        try {
            $this->notes->add('reader', $this->member, new NoteDraft('Read only.'));
            self::fail('A reader wrote a staff note.');
        } catch (NoteAccessDenied $noteAccessDenied) {
            self::assertSame('You may not do this to the notes of this record.', $noteAccessDenied->getMessage());
        }

        self::assertSame([], $this->store->notesOn($this->member, Scope::Staff, null));
        self::assertSame([], $this->events->events);
    }

    public function testAnyMemberWritesAPersonalNoteOnlyTheyRead(): void
    {
        $note = $this->notes->add('carol', $this->member, new NoteDraft('Met at the fair.', Scope::Personal));

        self::assertSame(Scope::Personal, $note->scope);
        self::assertSame([$note], $this->notes->notesOn('carol', $this->member));
        self::assertSame([], $this->notes->notesOn('ada', $this->member));
        self::assertSame($note, $this->notes->get('carol', $note->id));

        $this->expectException(NoteNotFound::class);
        $this->notes->get('ada', $note->id);
    }

    public function testTheMemberIsCheckedBeforeAnything(): void
    {
        $this->expectException(InvalidNote::class);
        $this->notes->add('ada@example.org', $this->member, new NoteDraft('Hi.'));
    }

    public function testARecordHoldsAtMostFiveHundredStaffNotes(): void
    {
        $this->fill(Scope::Staff, 'ada', AdminNotes::MAX_NOTES - 1);
        $this->notes->add('bob', $this->member, new NoteDraft('The last one.'));

        // The personal notes of a member count apart, and so does another record.
        $this->notes->add('ada', $this->member, new NoteDraft('Mine.', Scope::Personal));
        $this->notes->add('ada', new RecordRef('member', 'm-43'), new NoteDraft('Elsewhere.'));

        $this->expectExceptionObject(NoteLimitReached::notes('member:m-42', AdminNotes::MAX_NOTES));
        $this->notes->add('ada', $this->member, new NoteDraft('One too many.'));
    }

    public function testAMemberHoldsAtMostFiveHundredPersonalNotesOnARecord(): void
    {
        $this->fill(Scope::Personal, 'carol', AdminNotes::MAX_NOTES);
        $this->notes->add('dave', $this->member, new NoteDraft('Mine.', Scope::Personal));
        $this->notes->add('ada', $this->member, new NoteDraft('Staff.'));

        $this->expectException(NoteLimitReached::class);
        $this->notes->add('carol', $this->member, new NoteDraft('One too many.', Scope::Personal));
    }

    public function testTheAuthorEditsTheirNote(): void
    {
        $note = $this->notes->add('ada', $this->member, new NoteDraft('Called.'));
        $this->clock->sleep(60);

        $edited = $this->notes->edit('ada', $note->id, "  Called twice.\r\nNo answer. ");

        self::assertSame("Called twice.\nNo answer.", $edited->body);
        self::assertEquals($note->createdAt, $edited->createdAt);
        self::assertEquals($this->clock->now(), $edited->updatedAt);
        self::assertTrue($edited->isEdited());
        self::assertSame($edited, $this->store->find($note->id));
        self::assertEquals(new NoteEdited($note->id, 'member', 'm-42', 'staff', 'ada'), $this->events->events[1]);
    }

    public function testOnlyTheAuthorEditsANote(): void
    {
        $note = $this->notes->add('ada', $this->member, new NoteDraft('Called.'));

        $this->expectException(NoteAccessDenied::class);
        $this->notes->edit('boss', $note->id, 'Changed.');
    }

    public function testAnAuthorWhoMayNoLongerWriteNoLongerEdits(): void
    {
        $note = $this->notes->add('ada', $this->member, new NoteDraft('Called.'));
        $this->policy->writers = ['bob'];

        try {
            $this->notes->edit('ada', $note->id, 'Changed.');
            self::fail('An author who may no longer write edited.');
        } catch (NoteAccessDenied) {
        }

        self::assertSame('Called.', $this->notes->get('ada', $note->id)->body);
    }

    public function testAnEditedBodyIsChecked(): void
    {
        $note = $this->notes->add('ada', $this->member, new NoteDraft('Called.'));

        $this->expectException(InvalidNote::class);
        $this->notes->edit('ada', $note->id, "Bad\x07");
    }

    public function testAMemberEditsTheirPersonalNote(): void
    {
        $note = $this->notes->add('carol', $this->member, new NoteDraft('Met.', Scope::Personal));

        self::assertSame('Met twice.', $this->notes->edit('carol', $note->id, 'Met twice.')->body);
    }

    public function testTheAuthorDeletesTheirNote(): void
    {
        $note = $this->notes->add('ada', $this->member, new NoteDraft('Called.'));

        $this->notes->delete('ada', $note->id);

        self::assertNull($this->store->find($note->id));
        self::assertEquals(new NoteDeleted($note->id, 'member', 'm-42', 'staff', 'ada'), $this->events->events[1]);
    }

    public function testAManagerDeletesAnyStaffNote(): void
    {
        $note = $this->notes->add('ada', $this->member, new NoteDraft('Called.'));

        $this->notes->delete('boss', $note->id);

        self::assertNull($this->store->find($note->id));
        self::assertEquals(new NoteDeleted($note->id, 'member', 'm-42', 'staff', 'boss'), $this->events->events[1]);
    }

    public function testStaffWhoIsNotTheAuthorNorAManagerDoesNotDelete(): void
    {
        $note = $this->notes->add('ada', $this->member, new NoteDraft('Called.'));

        try {
            $this->notes->delete('bob', $note->id);
            self::fail('A colleague deleted a note.');
        } catch (NoteAccessDenied) {
        }

        self::assertInstanceOf(Note::class, $this->store->find($note->id));
    }

    public function testAnAuthorWhoMayNoLongerWriteDoesNotDelete(): void
    {
        $note = $this->notes->add('ada', $this->member, new NoteDraft('Called.'));
        $this->policy->writers = [];

        $this->expectException(NoteAccessDenied::class);
        $this->notes->delete('ada', $note->id);
    }

    public function testAManagerWhoDoesNotReadDoesNotDelete(): void
    {
        $note = $this->notes->add('ada', $this->member, new NoteDraft('Called.'));
        $this->policy->managers = ['eve'];

        $this->expectException(NoteNotFound::class);
        $this->notes->delete('eve', $note->id);
    }

    public function testAManagerDoesNotDeleteAnotherMembersPersonalNote(): void
    {
        $note = $this->notes->add('boss', $this->member, new NoteDraft('Mine.', Scope::Personal));
        $this->notes->delete('boss', $note->id);
        self::assertNull($this->store->find($note->id));

        $theirs = $this->notes->add('carol', $this->member, new NoteDraft('Mine.', Scope::Personal));
        $this->policy->readers[] = 'carol';

        $this->expectException(NoteNotFound::class);
        $this->notes->delete('boss', $theirs->id);
    }

    public function testStaffPinsANoteOnTopOfItsRecord(): void
    {
        $note = $this->notes->add('ada', $this->member, new NoteDraft('Do not refund again.'));
        $this->clock->sleep(5);

        $pinned = $this->notes->pin('bob', $note->id);

        self::assertTrue($pinned->isPinned());
        self::assertEquals($this->clock->now(), $pinned->pinnedAt);
        self::assertEquals($note->updatedAt, $pinned->updatedAt);
        self::assertSame($pinned, $this->store->find($note->id));
        self::assertEquals(new NotePinned($note->id, 'member', 'm-42', 'staff', 'bob'), $this->events->events[1]);

        self::assertSame($pinned, $this->notes->pin('ada', $note->id));
        self::assertCount(2, $this->events->events);
    }

    public function testARecordShowsAtMostThreePinnedNotes(): void
    {
        for ($i = 0; $i < AdminNotes::MAX_PINNED; ++$i) {
            $this->notes->pin('ada', $this->notes->add('ada', $this->member, new NoteDraft('Pinned '.$i))->id);
        }

        // Personal notes are pinned apart.
        $mine = $this->notes->add('ada', $this->member, new NoteDraft('Mine.', Scope::Personal));
        self::assertTrue($this->notes->pin('ada', $mine->id)->isPinned());

        $note = $this->notes->add('ada', $this->member, new NoteDraft('One too many.'));

        $this->expectExceptionObject(NoteLimitReached::pinned('member:m-42', AdminNotes::MAX_PINNED));
        $this->notes->pin('ada', $note->id);
    }

    public function testAReaderWhoMayNotWriteDoesNotPin(): void
    {
        $note = $this->notes->add('ada', $this->member, new NoteDraft('Called.'));

        $this->expectException(NoteAccessDenied::class);
        $this->notes->pin('reader', $note->id);
    }

    public function testStaffUnpinsANote(): void
    {
        $note = $this->notes->add('ada', $this->member, new NoteDraft('Called.'));
        self::assertSame($note, $this->notes->unpin('ada', $note->id));
        self::assertCount(1, $this->events->events);

        $this->notes->pin('ada', $note->id);
        $unpinned = $this->notes->unpin('bob', $note->id);

        self::assertFalse($unpinned->isPinned());
        self::assertSame($unpinned, $this->store->find($note->id));
        self::assertEquals(new NoteUnpinned($note->id, 'member', 'm-42', 'staff', 'bob'), $this->events->last());
    }

    public function testAReaderWhoMayNotWriteDoesNotUnpin(): void
    {
        $note = $this->notes->pin('ada', $this->notes->add('ada', $this->member, new NoteDraft('Called.'))->id);

        $this->expectException(NoteAccessDenied::class);
        $this->notes->unpin('reader', $note->id);
    }

    public function testANoteIsReadByWhomThePolicyLets(): void
    {
        $note = $this->notes->add('ada', $this->member, new NoteDraft('Called.'));

        self::assertSame($note, $this->notes->get('reader', $note->id));

        try {
            $this->notes->get('carol', $note->id);
            self::fail('A member the policy refuses read a staff note.');
        } catch (NoteNotFound $noteNotFound) {
            self::assertSame(\sprintf('There is no note "%s" here.', $note->id), $noteNotFound->getMessage());
        }
    }

    public function testAMissingNoteIsNotFound(): void
    {
        $this->expectException(NoteNotFound::class);
        $this->notes->get('ada', '01JEXAMP0E0000000000000000');
    }

    public function testAMalformedNoteIsRefused(): void
    {
        $this->expectException(InvalidNote::class);
        $this->notes->get('ada', 'note-1');
    }

    public function testTheMemberAskingForANoteIsChecked(): void
    {
        $this->expectException(InvalidNote::class);
        $this->notes->get('', '01JEXAMP0E0000000000000000');
    }

    public function testTheNotesOfARecordComePinnedFirstThenNewestFirst(): void
    {
        $first = $this->notes->add('ada', $this->member, new NoteDraft('First.'));
        $this->clock->sleep(1);
        $second = $this->notes->add('bob', $this->member, new NoteDraft('Second.'));
        $this->clock->sleep(1);
        $third = $this->notes->add('ada', $this->member, new NoteDraft('Third.'));
        $this->clock->sleep(1);
        $mine = $this->notes->add('ada', $this->member, new NoteDraft('Mine.', Scope::Personal));
        $this->notes->add('bob', $this->member, new NoteDraft('Bob only.', Scope::Personal));
        $this->notes->add('ada', new RecordRef('order', '7'), new NoteDraft('Another record.'));

        $this->clock->sleep(1);
        $first = $this->notes->pin('ada', $first->id);
        $this->clock->sleep(1);
        $second = $this->notes->pin('ada', $second->id);
        $this->events->clear();

        self::assertSame([$second, $first, $mine, $third], $this->notes->notesOn('ada', $this->member));
        self::assertEquals([new NotesViewed('ada', 'member', 'm-42')], $this->events->events);
    }

    public function testPinnedNotesPinnedInTheSameInstantComeNewestFirst(): void
    {
        $first = $this->notes->add('ada', $this->member, new NoteDraft('First.'));
        $second = $this->notes->add('ada', $this->member, new NoteDraft('Second.'));
        $first = $this->notes->pin('ada', $first->id);
        $second = $this->notes->pin('ada', $second->id);

        self::assertSame([$second, $first], $this->notes->notesOn('ada', $this->member));
    }

    public function testTheNotesOfARecordComeInPages(): void
    {
        $ids = [];

        for ($i = 0; $i < 5; ++$i) {
            $ids[] = $this->notes->add('ada', $this->member, new NoteDraft('Note '.$i))->id;
            $this->clock->sleep(1);
        }

        $pinned = $this->notes->pin('ada', $ids[0]);

        $page = $this->notes->notesOn('ada', $this->member, 2);
        self::assertSame([$pinned->id, $ids[4], $ids[3]], array_map(static fn (Note $note): string => $note->id, $page));

        $next = $this->notes->notesOn('ada', $this->member, 2, $ids[3]);
        self::assertSame([$ids[2], $ids[1]], array_map(static fn (Note $note): string => $note->id, $next));

        $last = $this->notes->notesOn('ada', $this->member, 2, $ids[1]);
        self::assertSame([], $last);

        // A next page holds no pinned note.
        self::assertCount(3, $this->notes->notesOn('ada', $this->member, AdminNotes::MAX_PAGE, $ids[4]));
    }

    public function testAPageHoldsFiftyNotesByDefault(): void
    {
        $this->fill(Scope::Staff, 'ada', 51);

        self::assertCount(50, $this->notes->notesOn('ada', $this->member));
    }

    public function testPinnedNotesComeLastPinnedFirstWhateverTheOrderTheyWereWritten(): void
    {
        $notes = [];

        for ($i = 0; $i < 3; ++$i) {
            $notes[] = $this->notes->add('ada', $this->member, new NoteDraft('Note '.$i))->id;
        }

        $order = [];

        foreach ([1, 0, 2] as $i) {
            $this->clock->sleep(1);
            $order[] = $this->notes->pin('ada', $notes[$i])->id;
        }

        self::assertSame(array_reverse($order), array_map(static fn (Note $note): string => $note->id, $this->notes->notesOn('ada', $this->member)));

        $order = [];
        $this->clock->sleep(1);

        foreach ([2, 1, 0] as $i) {
            $this->notes->unpin('ada', $notes[$i]);
        }

        foreach ([0, 2, 1] as $i) {
            $this->clock->sleep(1);
            $order[] = $this->notes->pin('ada', $notes[$i])->id;
        }

        self::assertSame(array_reverse($order), array_map(static fn (Note $note): string => $note->id, $this->notes->notesOn('ada', $this->member)));
    }

    public function testAPageHoldsOneToAHundredNotes(): void
    {
        self::assertSame([], $this->notes->notesOn('ada', $this->member, 1));
        self::assertSame([], $this->notes->notesOn('ada', $this->member, AdminNotes::MAX_PAGE));

        foreach ([0, AdminNotes::MAX_PAGE + 1] as $limit) {
            try {
                $this->notes->notesOn('ada', $this->member, $limit);
                self::fail(\sprintf('A page of %d notes was given.', $limit));
            } catch (InvalidNote $invalid) {
                self::assertSame('A page holds 1 to 100 notes.', $invalid->getMessage());
            }
        }
    }

    public function testTheCursorOfAPageIsANote(): void
    {
        $this->expectException(InvalidNote::class);
        $this->notes->notesOn('ada', $this->member, 10, 'after');
    }

    public function testTheMemberReadingTheNotesIsChecked(): void
    {
        $this->expectException(InvalidNote::class);
        $this->notes->notesOn('a@b', $this->member);
    }

    public function testReadingOnlyPersonalNotesDispatchesNothing(): void
    {
        $this->notes->add('carol', $this->member, new NoteDraft('Mine.', Scope::Personal));
        $this->events->clear();

        self::assertCount(1, $this->notes->notesOn('carol', $this->member));
        self::assertSame([], $this->events->events);
    }

    public function testTheCountIsOfTheNotesTheMemberReads(): void
    {
        $this->fill(Scope::Staff, 'ada', 3);
        $this->notes->add('ada', $this->member, new NoteDraft('Mine.', Scope::Personal));
        $this->notes->add('carol', $this->member, new NoteDraft('Carol.', Scope::Personal));

        $this->events->clear();

        self::assertSame(4, $this->notes->count('ada', $this->member));
        self::assertSame(3, $this->notes->count('reader', $this->member));
        self::assertSame(1, $this->notes->count('carol', $this->member));
        self::assertSame(0, $this->notes->count('dave', $this->member));
        self::assertSame([], $this->events->events);
    }

    public function testTheCountingMemberIsChecked(): void
    {
        $this->expectException(InvalidNote::class);
        $this->notes->count("a\nb", $this->member);
    }

    public function testTheRetentionDeletesOldNotes(): void
    {
        $old = $this->notes->add('ada', $this->member, new NoteDraft('Old.'));
        $oldPinned = $this->notes->pin('ada', $this->notes->add('ada', $this->member, new NoteDraft('Old, pinned.'))->id);
        $this->clock->sleep(86400 * 400);
        $recent = $this->notes->add('ada', $this->member, new NoteDraft('Recent.'));
        $this->events->clear();

        self::assertSame(1, $this->notes->expire(new DateInterval('P1Y'), keepPinned: true));
        self::assertNull($this->store->find($old->id));
        self::assertInstanceOf(Note::class, $this->store->find($oldPinned->id));
        self::assertEquals([new NotesExpired(1, new DateTimeImmutable('2026-12-05 10:00:00 UTC')->modify('+400 days')->sub(new DateInterval('P1Y')))], $this->events->events);

        self::assertSame(1, $this->notes->expire(new DateInterval('P1Y')));
        self::assertNull($this->store->find($oldPinned->id));
        self::assertInstanceOf(Note::class, $this->store->find($recent->id));

        self::assertSame(0, $this->notes->expire(new DateInterval('P1Y')));
        self::assertCount(2, $this->events->events);
    }

    public function testTheExportOfAMemberHoldsWhatTheyWroteAndTheStaffNotesAboutThem(): void
    {
        $ada = new RecordRef('member', 'ada');
        $written = $this->notes->add('ada', $this->member, new NoteDraft('About m-42.'));
        $this->clock->sleep(1);
        $mine = $this->notes->add('ada', $this->member, new NoteDraft('Mine.', Scope::Personal));
        $this->clock->sleep(1);
        $about = $this->notes->add('bob', $ada, new NoteDraft('About Ada.'));
        $this->notes->add('carol', $ada, new NoteDraft('Carol on Ada.', Scope::Personal));
        $this->events->clear();

        $export = $this->notes->exportOf('ada', $ada);

        self::assertSame([$written->toArray(), $mine->toArray()], $export['written']);
        self::assertSame([array_merge($about->toArray(), ['author' => null])], $export['about']);
        self::assertSame([], $this->events->events);

        self::assertSame([], $this->notes->exportOf('ada')['about']);
    }

    public function testTheExportOrdersNotesOldestFirst(): void
    {
        $ada = new RecordRef('member', 'ada');
        $first = $this->notes->add('bob', $ada, new NoteDraft('First.'));
        $this->clock->sleep(1);
        $second = $this->notes->add('bob', $ada, new NoteDraft('Second.'));
        $this->notes->delete('bob', $first->id);
        $this->store->save($first);

        $export = $this->notes->exportOf('bob', $ada);

        self::assertSame([$first->id, $second->id], array_column($export['written'], 'id'));
        self::assertSame([$first->id, $second->id], array_column($export['about'], 'id'));
    }

    public function testTheExportedMemberIsChecked(): void
    {
        $this->expectException(InvalidNote::class);
        $this->notes->exportOf('');
    }

    public function testForgettingAMemberDeletesTheirPersonalNotesAndUnnamesTheirStaffNotes(): void
    {
        $staff = $this->notes->add('ada', $this->member, new NoteDraft('Called.'));
        $this->notes->add('ada', $this->member, new NoteDraft('Mine.', Scope::Personal));
        $this->notes->add('ada', new RecordRef('order', '7'), new NoteDraft('Mine too.', Scope::Personal));

        $other = $this->notes->add('carol', $this->member, new NoteDraft('Carol.', Scope::Personal));

        self::assertSame(2, $this->notes->forgetMember('ada'));

        $kept = $this->store->find($staff->id);
        self::assertInstanceOf(Note::class, $kept);
        self::assertNull($kept->author);
        self::assertSame('Called.', $kept->body);
        self::assertSame($other, $this->store->find($other->id));
        self::assertSame([], $this->store->notesBy('ada'));
    }

    public function testTheForgottenMemberIsChecked(): void
    {
        $this->expectException(InvalidNote::class);
        $this->notes->forgetMember('');
    }

    public function testForgettingARecordDeletesAllItsNotes(): void
    {
        $this->notes->add('ada', $this->member, new NoteDraft('Called.'));
        $this->notes->add('carol', $this->member, new NoteDraft('Mine.', Scope::Personal));

        $other = $this->notes->add('ada', new RecordRef('order', '7'), new NoteDraft('Kept.'));

        self::assertSame(2, $this->notes->forgetRecord($this->member));
        self::assertSame(0, $this->notes->count('ada', $this->member));
        self::assertSame($other, $this->store->find($other->id));
    }

    public function testTheServiceRunsWithoutADispatcher(): void
    {
        $notes = new AdminNotes($this->store, $this->policy, $this->clock);
        $note = $notes->add('ada', $this->member, new NoteDraft('Called.'));
        $notes->edit('ada', $note->id, 'Called again.');
        $notes->pin('ada', $note->id);
        $notes->unpin('ada', $note->id);
        $notes->notesOn('ada', $this->member);
        $notes->delete('ada', $note->id);
        $notes->add('ada', $this->member, new NoteDraft('Old.'));

        $this->clock->sleep(86400 * 2);

        self::assertSame(1, $notes->expire(new DateInterval('P1D')));
    }

    private function fill(Scope $scope, string $author, int $count): void
    {
        for ($i = 0; $i < $count; ++$i) {
            $this->notes->add($author, $this->member, new NoteDraft('Note '.$i, $scope));
        }
    }
}
