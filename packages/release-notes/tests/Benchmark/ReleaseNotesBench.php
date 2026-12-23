<?php

declare(strict_types=1);

namespace Phil\ReleaseNotes\Tests\Benchmark;

use DateTimeImmutable;
use Phil\Bench\Attribute\Groups;
use Phil\ReleaseNotes\Audience;
use Phil\ReleaseNotes\InMemoryReadMarkers;
use Phil\ReleaseNotes\InMemoryReleaseNotesStore;
use Phil\ReleaseNotes\RecordingPublisher;
use Phil\ReleaseNotes\WhatsNew;
use Symfony\Component\Clock\MockClock;

/**
 * What an application asks most, over the in-memory store, so that the library's own work shows: the badge and the
 * first page of the panel over two thousand notes, and a long release recorded as a migration run announces it.
 */
#[Groups('release-notes')]
final readonly class ReleaseNotesBench
{
    private WhatsNew $whatsNew;

    private string $message;

    public function __construct()
    {
        $store = new InMemoryReleaseNotesStore();
        $markers = new InMemoryReadMarkers();
        $clock = new MockClock('2026-01-01 10:00:00');
        $publisher = new RecordingPublisher($store, ['notes' => 'fr'], $clock);

        for ($day = 0; $day < 200; ++$day) {
            $lines = [];

            for ($i = 0; $i < 10; ++$i) {
                $lines[] = \sprintf('* [%s] [%s] Note %d of day %d, with a [link](https://example.org/doc/%d).', ['new', 'improved', 'fixed'][$i % 3], 0 === $i % 4 ? 'admins' : 'members', $i, $day, $i);
            }

            $publisher->publish('notes', implode("\n", $lines));
            $clock->sleep(86_400);
        }

        $markers->markRead('ada', new DateTimeImmutable('2026-06-01 10:00:00'));
        $this->whatsNew = new WhatsNew($store, $markers, $clock);
        $this->message = "# A new release\n\n".str_repeat("* [improved] A note of a long release, read line by line.\n", 500);
    }

    public function benchUnreadBadgeOverTwoThousandNotes(): void
    {
        $this->whatsNew->unread('ada', 'fr', Audience::Admins);
    }

    public function benchFirstPageOverTwoThousandNotes(): void
    {
        $this->whatsNew->latest('fr', Audience::Members);
    }

    public function benchRecordAReleaseOfFiveHundredNotes(): void
    {
        new RecordingPublisher(new InMemoryReleaseNotesStore(), ['notes' => 'fr'], new MockClock('2026-12-05'))->publish('notes', $this->message);
    }
}
