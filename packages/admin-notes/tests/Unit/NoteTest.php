<?php

declare(strict_types=1);

namespace Phil\AdminNotes\Tests\Unit;

use DateTimeImmutable;
use Phil\AdminNotes\Note;
use Phil\AdminNotes\RecordRef;
use Phil\AdminNotes\Scope;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Note::class)]
final class NoteTest extends TestCase
{
    private Note $note;

    protected function setUp(): void
    {
        $at = new DateTimeImmutable('2026-12-05 10:00:00+00:00');
        $this->note = new Note('01JEXAMP0E0000000000000000', new RecordRef('member', 'm-42'), Scope::Staff, 'ada', 'Called.', $at, $at);
    }

    public function testANewNoteIsNeitherPinnedNorEdited(): void
    {
        self::assertFalse($this->note->isPinned());
        self::assertFalse($this->note->isEdited());
        self::assertNull($this->note->pinnedAt);
    }

    public function testANoteWithANewBodyIsEdited(): void
    {
        $later = new DateTimeImmutable('2026-12-05 10:00:01+00:00');
        $edited = $this->note->withBody('Called twice.', $later);

        self::assertSame('Called twice.', $edited->body);
        self::assertSame($later, $edited->updatedAt);
        self::assertSame($this->note->createdAt, $edited->createdAt);
        self::assertTrue($edited->isEdited());
        self::assertSame('Called.', $this->note->body);
        self::assertSame([$this->note->id, $this->note->record, $this->note->scope, $this->note->author], [$edited->id, $edited->record, $edited->scope, $edited->author]);
    }

    public function testANoteIsPinnedAndUnpinned(): void
    {
        $at = new DateTimeImmutable('2026-12-06 08:00:00+00:00');
        $pinned = $this->note->withBody('Called twice.', $at)->withPinnedAt($at);

        self::assertTrue($pinned->isPinned());
        self::assertSame($at, $pinned->pinnedAt);
        self::assertSame('Called twice.', $pinned->body);
        self::assertSame($at, $pinned->updatedAt);
        self::assertFalse($pinned->withPinnedAt(null)->isPinned());
        self::assertSame($at, $pinned->withoutAuthor()->pinnedAt);
    }

    public function testANoteWithoutAuthorKeepsTheRest(): void
    {
        $at = new DateTimeImmutable('2026-12-06 08:00:00+00:00');
        $note = $this->note->withBody('Called twice.', $at)->withoutAuthor();

        self::assertNull($note->author);
        self::assertSame('Called twice.', $note->body);
        self::assertSame($at, $note->updatedAt);
        self::assertSame($this->note->createdAt, $note->createdAt);
    }

    public function testANoteGivesItsData(): void
    {
        self::assertSame([
            'id' => '01JEXAMP0E0000000000000000',
            'record_type' => 'member',
            'record_id' => 'm-42',
            'scope' => 'staff',
            'author' => 'ada',
            'body' => 'Called.',
            'created_at' => '2026-12-05T10:00:00+00:00',
            'updated_at' => '2026-12-05T10:00:00+00:00',
            'pinned_at' => null,
        ], $this->note->toArray());

        self::assertSame('2026-12-06T08:00:00+00:00', $this->note->withPinnedAt(new DateTimeImmutable('2026-12-06 08:00:00+00:00'))->toArray()['pinned_at']);
    }
}
