<?php

declare(strict_types=1);

namespace Phil\ReleaseNotes\Tests\Unit;

use Phil\Migration\Announcer;
use Phil\Migration\Channel;
use Phil\Migration\Release;
use Phil\ReleaseNotes\Audience;
use Phil\ReleaseNotes\Category;
use Phil\ReleaseNotes\Exception\InvalidReleaseNote;
use Phil\ReleaseNotes\InMemoryReleaseNotesStore;
use Phil\ReleaseNotes\RecordingPublisher;
use Phil\ReleaseNotes\ReleaseNote;
use Phil\ReleaseNotes\Tests\Unit\Fixture\RecordingChat;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(RecordingPublisher::class)]
final class RecordingPublisherTest extends TestCase
{
    private InMemoryReleaseNotesStore $store;

    private MockClock $clock;

    protected function setUp(): void
    {
        $this->store = new InMemoryReleaseNotesStore();
        $this->clock = new MockClock('2026-12-05 10:00:00');
    }

    public function testTheNotesOfARunAreKeptInTheLocaleOfEachRecordedTransport(): void
    {
        $chat = new RecordingChat();
        $publisher = new RecordingPublisher($this->store, ['release_notes_fr' => 'fr', 'release_notes_en' => 'en'], $this->clock, $chat);
        $announcer = new Announcer([
            new Channel('release_notes_fr', 'fr', maxLength: 100_000),
            new Channel('release_notes_en', 'en', maxLength: 100_000),
            new Channel('discord', 'fr', title: '# A new release'),
        ], $publisher);

        $announcer->announce(new Release([
            ['fr' => '* Nouveau calendrier.', 'en' => '* A new calendar.'],
            ['fr' => '* [fixed] [admins] Export corrigé.', 'en' => '* [fixed] [admins] Export fixed.'],
        ]));

        $french = $this->store->latest('fr', [Audience::Members, Audience::Admins], 10);
        self::assertSame(['Export corrigé.', 'Nouveau calendrier.'], array_map(static fn (ReleaseNote $note): string => $note->line->text, $french));
        self::assertSame(Category::Fixed, $french[0]->line->category);
        self::assertSame(Audience::Admins, $french[0]->line->audience);
        self::assertSame('2026-12-05 10:00:00', $french[0]->publishedAt->format('Y-m-d H:i:s'));
        self::assertSame(2, $this->store->countSince('en', [Audience::Members, Audience::Admins], null));
        self::assertSame([['discord', "# A new release\n\n* Nouveau calendrier.\n* [fixed] [admins] Export corrigé."]], $chat->sent);
    }

    public function testATitleAndBlankLinesAreLeftOutAndANoteRepeatedIsKeptOnce(): void
    {
        $publisher = new RecordingPublisher($this->store, ['notes' => 'fr'], $this->clock);

        $publisher->publish('notes', "# A new release (1/2)\n\n* One.\n* Two.");
        $publisher->publish('notes', "## Continued (2/2)\n\n* Three.\n* One.");

        self::assertSame(3, $this->store->countSince('fr', [Audience::Members], null));
    }

    public function testItemsThatAreNoNotesFailTheMessageOnceTheOthersAreKept(): void
    {
        $publisher = new RecordingPublisher($this->store, ['notes' => 'fr'], $this->clock);

        try {
            $publisher->publish('notes', "* One.\n* \n* Two.\n* A\ttab.\n* Three.");
            self::fail('An empty item is refused.');
        } catch (InvalidReleaseNote $invalidReleaseNote) {
            self::assertSame(3, $this->store->countSince('fr', [Audience::Members], null));
            self::assertSame(
                '2 notes are not kept: A release note is one line of 1 to 1000 visible characters, without a control character nor one that turns the direction of the text; "" is not. A release note is one line of 1 to 1000 visible characters, without a control character nor one that turns the direction of the text; "A	tab." is not.',
                $invalidReleaseNote->getMessage(),
            );
        }
    }

    public function testAMessageOnAnotherTransportGoesOnAndIsNotKept(): void
    {
        $chat = new RecordingChat();
        new RecordingPublisher($this->store, ['notes' => 'fr'], $this->clock, $chat)->publish('discord', '* One.');

        self::assertSame([['discord', '* One.']], $chat->sent);
        self::assertSame(0, $this->store->countSince('fr', [Audience::Members], null));
    }

    public function testAMessageOnAnotherTransportWithoutAPublisherToPassItToIsRefused(): void
    {
        $this->expectException(InvalidReleaseNote::class);
        $this->expectExceptionMessageIs('No publisher sends on the transport "discord".');

        new RecordingPublisher($this->store, ['notes' => 'fr'], $this->clock)->publish('discord', '* One.');
    }

    public function testAnUnnamedTransportIsRefused(): void
    {
        $this->expectException(InvalidReleaseNote::class);
        $this->expectExceptionMessageIs('A recorded transport has a name.');

        new RecordingPublisher($this->store, [' ' => 'fr'], $this->clock);
    }

    public function testAMalformedLocaleIsRefused(): void
    {
        $this->expectException(InvalidReleaseNote::class);
        $this->expectExceptionMessageIs('A locale is a language, and maybe a region: "fr" or "fr_CA"; "fr-CA" is not.');

        new RecordingPublisher($this->store, ['notes' => 'fr-CA'], $this->clock);
    }

    public function testATransportNamedByADigitIsTaken(): void
    {
        $publisher = new RecordingPublisher($this->store, ['0' => 'fr'], $this->clock);
        $publisher->publish('0', '* One.');

        self::assertSame(1, $this->store->countSince('fr', [Audience::Members], null));
    }
}
