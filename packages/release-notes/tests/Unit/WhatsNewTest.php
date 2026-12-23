<?php

declare(strict_types=1);

namespace Phil\ReleaseNotes\Tests\Unit;

use DateTimeImmutable;
use DateTimeZone;
use Phil\ReleaseNotes\Audience;
use Phil\ReleaseNotes\Contract\ReadMarkers;
use Phil\ReleaseNotes\Contract\ReleaseNotesStore;
use Phil\ReleaseNotes\Exception\InvalidReleaseNote;
use Phil\ReleaseNotes\InMemoryReadMarkers;
use Phil\ReleaseNotes\InMemoryReleaseNotesStore;
use Phil\ReleaseNotes\NoteLine;
use Phil\ReleaseNotes\ReleaseNote;
use Phil\ReleaseNotes\WhatsNew;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(WhatsNew::class)]
#[CoversClass(InMemoryReleaseNotesStore::class)]
#[CoversClass(InMemoryReadMarkers::class)]
final class WhatsNewTest extends TestCase
{
    private InMemoryReleaseNotesStore $store;

    private InMemoryReadMarkers $markers;

    private WhatsNew $whatsNew;

    protected function setUp(): void
    {
        $this->store = new InMemoryReleaseNotesStore();
        $this->markers = new InMemoryReadMarkers();
        $clock = new MockClock('2026-12-01 10:00:00', 'UTC');
        $this->whatsNew = new WhatsNew($this->store, $this->markers, $clock);
    }

    public function testTheLatestNotesComeNewestFirstInTheReadersLocaleAndAudience(): void
    {
        $this->add('* First.', 'fr', '2026-12-01 10:00:00');
        $this->add('* [admins] For the staff.', 'fr', '2026-12-02 10:00:00');
        $this->add('* In English.', 'en', '2026-12-03 10:00:00');
        $this->add('* Third.', 'fr', '2026-12-04 10:00:00');

        self::assertSame(['Third.', 'First.'], $this->texts($this->whatsNew->latest('fr', Audience::Members)));
        self::assertSame(['Third.', 'For the staff.', 'First.'], $this->texts($this->whatsNew->latest('fr', Audience::Admins)));
        self::assertSame(['In English.'], $this->texts($this->whatsNew->latest('en', Audience::Admins)));
        self::assertSame(['Third.'], $this->texts($this->whatsNew->latest('fr', Audience::Admins, 1)));
    }

    public function testNotesOfTheSameMomentComeLastKeptFirst(): void
    {
        $this->add('* One.', 'fr', '2026-12-01 10:00:00');
        $this->add('* Two.', 'fr', '2026-12-01 10:00:00');
        $this->add('* Three.', 'fr', '2026-12-01 10:00:00');
        $this->add('* Earlier.', 'fr', '2026-11-30 10:00:00');

        self::assertSame(['Three.', 'Two.', 'One.', 'Earlier.'], $this->texts($this->whatsNew->latest('fr', Audience::Members)));
    }

    public function testTwentyNotesComeByDefaultAndAHundredAtMost(): void
    {
        for ($i = 0; $i < 120; ++$i) {
            $this->add('* Note '.$i.'.', 'fr', '2026-12-01 10:00:00');
        }

        self::assertCount(20, $this->whatsNew->latest('fr', Audience::Members));
        self::assertCount(100, $this->whatsNew->latest('fr', Audience::Members, 100));
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function refusedLimits(): iterable
    {
        yield 'none' => [0];
        yield 'too many' => [101];
    }

    #[DataProvider('refusedLimits')]
    public function testAPageOutOfBoundsIsRefused(int $limit): void
    {
        $this->expectException(InvalidReleaseNote::class);
        $this->expectExceptionMessageIs('A page holds 1 to 100 notes; '.$limit.' is out of bounds.');

        $this->whatsNew->latest('fr', Audience::Members, $limit);
    }

    public function testAMalformedLocaleIsRefused(): void
    {
        $this->expectException(InvalidReleaseNote::class);

        $this->whatsNew->latest('fr-CA', Audience::Members);
    }

    public function testAMemberWhoNeverReadHasEveryNoteOfTheirAudienceUnread(): void
    {
        $this->add('* One.', 'fr', '2026-12-01 09:00:00');
        $this->add('* [admins] Staff.', 'fr', '2026-12-01 09:00:00');
        $this->add('* English.', 'en', '2026-12-01 09:00:00');

        self::assertSame(1, $this->whatsNew->unread('ada', 'fr', Audience::Members));
        self::assertSame(2, $this->whatsNew->unread('ada', 'fr', Audience::Admins));
    }

    /**
     * A database column often keeps the time without its zone: both sides of the comparison are written in UTC. The
     * moments are compared as text, since two dates of the same instant are equal whatever their zones.
     */
    public function testTheMomentReadIsKeptAndComparedInUtc(): void
    {
        $markers = $this->createMock(ReadMarkers::class);
        $markers->expects($this->once())->method('markRead')->with('ada', self::callback(static fn (DateTimeImmutable $at): bool => '2026-12-01 15:00:00 UTC' === $at->format('Y-m-d H:i:s e')));
        $markers->method('lastRead')->willReturn(new DateTimeImmutable('2026-12-01 10:00:00', new DateTimeZone('America/Toronto')));
        $store = $this->createMock(ReleaseNotesStore::class);
        $store->expects($this->once())->method('countSince')->with('fr', [Audience::Members], self::callback(static fn (DateTimeImmutable $since): bool => '2026-12-01 15:00:00 UTC' === $since->format('Y-m-d H:i:s e')))->willReturn(0);

        $whatsNew = new WhatsNew($store, $markers, new MockClock('2026-12-01 10:00:00', 'America/Toronto'));
        $whatsNew->markAllRead('ada');
        $whatsNew->unread('ada', 'fr', Audience::Members);
    }

    public function testNotesAnnouncedAfterTheMemberReadAreUnread(): void
    {
        $this->add('* Before.', 'fr', '2026-12-01 09:00:00');
        $this->whatsNew->markAllRead('ada');

        self::assertEquals(new DateTimeImmutable('2026-12-01 10:00:00 UTC'), $this->markers->lastRead('ada'));
        self::assertSame(0, $this->whatsNew->unread('ada', 'fr', Audience::Members));

        $this->add('* At the same moment.', 'fr', '2026-12-01 10:00:00');
        $this->add('* After.', 'fr', '2026-12-01 10:00:01');

        self::assertSame(1, $this->whatsNew->unread('ada', 'fr', Audience::Members));
        self::assertSame(3, $this->whatsNew->unread('grace', 'fr', Audience::Members));
        self::assertNull($this->markers->lastRead('grace'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedMembers(): iterable
    {
        yield 'empty' => [''];
        yield 'a line break' => ["ada\n"];
        yield 'a delete' => ["ada\x7F"];
        yield 'too long' => [str_repeat('a', 256)];
    }

    #[DataProvider('refusedMembers')]
    public function testAMalformedMemberIsRefusedWhenCounting(string $member): void
    {
        $this->expectException(InvalidReleaseNote::class);
        $this->expectExceptionMessageIs('A member is named by 1 to 255 bytes without a control character; "'.mb_substr($member, 0, 40).'" is not.');

        $this->whatsNew->unread($member, 'fr', Audience::Members);
    }

    #[DataProvider('refusedMembers')]
    public function testAMalformedMemberIsRefusedWhenMarking(string $member): void
    {
        $this->expectException(InvalidReleaseNote::class);

        $this->whatsNew->markAllRead($member);
    }

    public function testTheMessageCutsAMemberToFortyCharactersNotBytes(): void
    {
        $this->expectException(InvalidReleaseNote::class);
        $this->expectExceptionMessageIs('A member is named by 1 to 255 bytes without a control character; "'.str_repeat('é', 40).'" is not.');

        $this->whatsNew->markAllRead(str_repeat('é', 50)."\n");
    }

    public function testTheLongestMemberIsTaken(): void
    {
        $member = str_repeat('a', 255);
        $this->whatsNew->markAllRead($member);

        self::assertNotNull($this->markers->lastRead($member));
    }

    public function testTheStoreKeepsANoteOnce(): void
    {
        $note = new ReleaseNote(new NoteLine('Once.'), 'fr', new DateTimeImmutable('2026-12-01 10:00:00 UTC'));

        self::assertTrue($this->store->add($note));
        self::assertFalse($this->store->add(new ReleaseNote(new NoteLine('Once.'), 'fr', new DateTimeImmutable('2026-12-01 18:00:00 UTC'))));
        self::assertSame(1, $this->store->countSince('fr', [Audience::Members], null));
    }

    private function add(string $line, string $locale, string $at): void
    {
        $note = NoteLine::parse($line);
        self::assertNotNull($note);
        $this->store->add(new ReleaseNote($note, $locale, new DateTimeImmutable($at, new DateTimeZone('UTC'))));
    }

    /**
     * @param list<ReleaseNote> $notes
     *
     * @return list<string>
     */
    private function texts(array $notes): array
    {
        return array_map(static fn (ReleaseNote $note): string => $note->line->text, $notes);
    }
}
