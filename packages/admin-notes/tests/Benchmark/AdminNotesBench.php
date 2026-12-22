<?php

declare(strict_types=1);

namespace Phil\AdminNotes\Tests\Benchmark;

use Phil\AdminNotes\AdminNotes;
use Phil\AdminNotes\InMemoryAdminNotesStore;
use Phil\AdminNotes\NoteDraft;
use Phil\AdminNotes\RecordRef;
use Phil\AdminNotes\Scope;
use Phil\AdminNotes\StaffListPolicy;
use Phil\Bench\Attribute\Groups;
use Symfony\Component\Clock\MockClock;

/**
 * What a record's page asks most, over the in-memory store, so that the library's own work shows: the first page of a
 * record full of notes, three of them pinned, its count for a badge, and a draft read from a form.
 */
#[Groups('admin-notes')]
final readonly class AdminNotesBench
{
    private AdminNotes $notes;

    private RecordRef $record;

    public function __construct()
    {
        $clock = new MockClock('2026-12-05 10:00:00');
        $this->notes = new AdminNotes(new InMemoryAdminNotesStore(), new StaffListPolicy(['ada']), $clock);
        $this->record = new RecordRef('member', '42');

        for ($i = 0; $i < AdminNotes::MAX_NOTES; ++$i) {
            $note = $this->notes->add('ada', $this->record, new NoteDraft('Called on day '.$i.", no answer.\nWill try again."));

            if ($i < AdminNotes::MAX_PINNED) {
                $this->notes->pin('ada', $note->id);
            }

            $clock->sleep(60);
        }

        for ($i = 0; $i < 50; ++$i) {
            $this->notes->add('ada', $this->record, new NoteDraft('Memo '.$i, Scope::Personal));
        }
    }

    public function benchFirstPageOfAFullRecord(): void
    {
        $this->notes->notesOn('ada', $this->record);
    }

    public function benchCountOfAFullRecord(): void
    {
        $this->notes->count('ada', $this->record);
    }

    public function benchReadADraft(): void
    {
        NoteDraft::fromArray(['body' => str_repeat("A line of a long note.\r\n", 200), 'scope' => 'staff']);
    }
}
