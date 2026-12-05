<?php

declare(strict_types=1);

namespace Phil\PageProtection\Tests\Unit;

use DateTimeImmutable;
use Phil\PageProtection\Gesture;
use Phil\PageProtection\InMemoryJournal;
use Phil\PageProtection\JournalAction;
use Phil\PageProtection\JournalEntry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(InMemoryJournal::class)]
#[CoversClass(JournalEntry::class)]
#[CoversClass(JournalAction::class)]
final class JournalTest extends TestCase
{
    public function testTheLinesOfASubjectComeInOrder(): void
    {
        $journal = new InMemoryJournal();
        $first = new JournalEntry('page:1', Gesture::Edit, JournalAction::Protected, new DateTimeImmutable('2026-12-01'), 'Edit war', 'admin', 'sysop');
        $other = new JournalEntry('page:2', Gesture::Edit, JournalAction::Protected, new DateTimeImmutable('2026-12-01'), 'Spam', 'admin', 'sysop');
        $second = new JournalEntry('page:1', Gesture::Edit, JournalAction::Lifted, new DateTimeImmutable('2026-12-02'), 'Calm again', 'admin', 'sysop');
        $journal->record($first);
        $journal->record($other);
        $journal->record($second);

        self::assertSame([$first, $second], $journal->of('page:1'));
        self::assertSame([$other], $journal->of('page:2'));
        self::assertSame([], $journal->of('page:3'));
    }

    public function testAMemberIsReplacedInTheLines(): void
    {
        $journal = new InMemoryJournal();
        $until = new DateTimeImmutable('2026-12-08');
        $journal->record(new JournalEntry('page:1', Gesture::Edit, JournalAction::Protected, new DateTimeImmutable('2026-12-01'), 'Edit war', 'admin', 'sysop', $until, true));
        $journal->record(new JournalEntry('page:1', Gesture::Edit, JournalAction::Expired, new DateTimeImmutable('2026-12-08'), 'Edit war'));
        $journal->record(new JournalEntry('page:2', Gesture::Move, JournalAction::Protected, new DateTimeImmutable('2026-12-01'), 'Spam', 'other', 'sysop'));

        self::assertSame(1, $journal->replaceMember('admin', 'erased-1'));
        self::assertEquals(
            [
                new JournalEntry('page:1', Gesture::Edit, JournalAction::Protected, new DateTimeImmutable('2026-12-01'), 'Edit war', 'erased-1', 'sysop', $until, true),
                new JournalEntry('page:1', Gesture::Edit, JournalAction::Expired, new DateTimeImmutable('2026-12-08'), 'Edit war'),
            ],
            $journal->of('page:1'),
        );
        self::assertSame('other', $journal->of('page:2')[0]->actor);
        self::assertSame(0, $journal->replaceMember('admin', 'erased-1'));
    }

    public function testALineWithoutActorLevelEndOrCascadeHasNone(): void
    {
        $entry = new JournalEntry('page:1', Gesture::Edit, JournalAction::Expired, new DateTimeImmutable('2026-12-08'), 'Edit war');

        self::assertNull($entry->actor);
        self::assertNull($entry->level);
        self::assertNull($entry->until);
        self::assertFalse($entry->cascade);
    }

    public function testTheActionsAreStable(): void
    {
        self::assertSame(['protected', 'changed', 'lifted', 'expired'], array_map(static fn (JournalAction $action): string => $action->value, JournalAction::cases()));
    }
}
