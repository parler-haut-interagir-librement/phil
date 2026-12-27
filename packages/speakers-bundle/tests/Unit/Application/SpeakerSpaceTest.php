<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Tests\Unit\Application;

use Closure;
use Override;
use Phil\SpeakersBundle\Application\Attendee;
use Phil\SpeakersBundle\Application\AttendeeMessages;
use Phil\SpeakersBundle\Application\SpeakerSpace;
use Phil\SpeakersBundle\Application\View\SpaceTalk;
use Phil\SpeakersBundle\Application\View\SpaceView;
use Phil\SpeakersBundle\Domain\Enum\Refusal;
use Phil\SpeakersBundle\Domain\Enum\SlidesAudience;
use Phil\SpeakersBundle\Domain\Event\SpeakerUpdated;
use Phil\SpeakersBundle\Domain\Event\TalkUpdated;
use Phil\SpeakersBundle\Domain\ValueObject\SpeakerProfile;
use Phil\SpeakersBundle\Tests\Unit\Fixture\Refused;
use Phil\SpeakersBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(SpeakerSpace::class)]
#[CoversClass(SpaceView::class)]
#[CoversClass(SpaceTalk::class)]
final class SpeakerSpaceTest extends TestCase
{
    use Refused;

    private World $world;

    private string $ana;

    private string $token;

    #[Override]
    protected function setUp(): void
    {
        $this->world = World::inMemory();
        $this->world->event();

        $this->ana = $this->world->speaker('Ana', 'spring')->id;
        $this->token = $this->world->token($this->ana);
        $this->world->registrations->people = [new Attendee('zoe', 'Zoé', 'zoe@example.org'), new Attendee('ben', 'Ben')];
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->world->removeFiles();
    }

    public function testWhatTheSpaceShows(): void
    {
        $ben = $this->world->speaker('Ben', 'spring')->id;
        $this->world->event('autumn');
        $this->world->events->invite('autumn', $this->ana);
        $this->world->talks->create('autumn', 'Elsewhere', null, [$this->ana]);
        $this->world->talks->create('spring', 'Of another', null, [$ben]);

        $talk = $this->world->talk($ben, $this->ana)->id;
        $quiet = $this->world->talks->create('spring', 'Quiet', null, [$this->ana], 'empty')->id;
        $this->world->talks->noteRoom('spring', 'Room B', 'Left door');
        $this->world->events->writeBiography('spring', $this->ana, 'Here');
        $this->world->slides->addAddress($talk, 'Deck', 'https://example.org/deck');
        $this->world->messages->send($talk, $this->ana, 'Hello', 'Come early.');
        $this->world->clock->modify('2027-04-10 15:00');
        $this->world->feedback->give($talk, 'zoe', 5);
        $this->world->feedback->give($talk, 'ben', 4);

        $view = $this->world->space->view($this->token);
        self::assertInstanceOf(SpaceView::class, $view);
        self::assertSame([$this->ana, 'Ana', false, 'Spring Days', 'America/Toronto', '10 09:00', '11 18:00', '10 09:00', false, 'Here', null], [$view->speaker, $view->profile->name, $view->published, $view->event, $view->timezone, $view->startsAt->format('d H:i'), $view->endsAt->format('d H:i'), $view->editableUntil->format('d H:i'), $view->editable, $view->biography, $view->availability]);

        [$first, $second] = $view->talks;
        self::assertCount(2, $view->talks);
        self::assertSame([$talk, '10 10:00', ['Ben', 'Ana'], 1, 'Left door', 4.5, 2, 2, ['Zoé', 'Ben'], 4], [$first->talk->id, $first->interval?->start->format('d H:i'), $first->speakers, \count($first->slides), $first->roomNote, $first->rating, \count($first->feedback), $first->attendeeCount, $first->attendees, $first->messagesLeft]);
        self::assertSame([$quiet, null, ['Ana'], [], null, null, [], 0, [], 5], [$second->talk->id, $second->interval, $second->speakers, $second->slides, $second->roomNote, $second->rating, $second->feedback, $second->attendeeCount, $second->attendees, $second->messagesLeft]);
        self::assertSame([[500, null], [500, null]], $this->world->registrations->pages);

        // A co-speaker whose row went by another way leaves no empty name.
        $this->world->connection->executeStatement('DELETE FROM phil_speakers_speaker WHERE id = ?', [$ben]);
        self::assertSame(['Ana'], $this->world->space->view($this->token)?->talks[0]->speakers);
    }

    public function testASpaceWithoutADirectoryOfTheAttendees(): void
    {
        $world = $this->world;
        $talk = $world->talk($this->ana);
        $messages = new AttendeeMessages($world->messageRows, $world->clock);
        $space = new SpeakerSpace($world->links, $world->speakers, $world->events, $world->speakerRows, $world->talkRows, $world->slides, $world->feedbackRows, $world->messageRows, $messages, $world->clock);
        $shown = $space->view($this->token)->talks[0] ?? null;

        self::assertSame([null, [], 0], [$shown?->attendeeCount, $shown?->attendees, $shown?->messagesLeft]);
        $space->rewriteTalk($this->token, $talk->id, 'Atlas', null, 1);
        self::assertSame('Atlas', $world->talks->get($talk->id)->title());
    }

    public function testALinkThatOpensNothing(): void
    {
        foreach (['', 'unknown', $this->token.'x'] as $token) {
            self::assertNull($this->world->space->view($token));
            self::assertNotFound('space', fn () => $this->world->space->saveProfile($token, new SpeakerProfile('X'), null, true));
            self::assertNotFound('space', fn () => $this->world->space->giveAvailability($token, null));
        }

        // The rows gone by another way than the bundle's.
        self::assertNotNull($this->world->space->view($this->token));
        $this->world->connection->executeStatement("UPDATE phil_speakers_event SET id = 'autumn'");
        self::assertNull($this->world->space->view($this->token));
        $this->world->connection->executeStatement("UPDATE phil_speakers_event SET id = 'spring'");
        $this->world->connection->executeStatement('DELETE FROM phil_speakers_speaker');
        self::assertNull($this->world->space->view($this->token));
    }

    public function testTheProfileIsSavedAtOnce(): void
    {
        $this->world->listeners->forget();
        $this->world->space->saveProfile($this->token, new SpeakerProfile('Ana Lopes'), 'Here', true);

        $view = $this->world->space->view($this->token);

        self::assertSame(['Ana Lopes', 'Here', true], [$view?->profile->name, $view?->biography, $view?->published]);
        self::assertEquals([new SpeakerUpdated($this->ana)], $this->world->listeners->heard());
    }

    /**
     * A listener that fails leaves the profile and the public page as the form said, not the one without the other.
     */
    public function testAListenerThatFailsLeavesNoHalfProfile(): void
    {
        $this->world->space->saveProfile($this->token, new SpeakerProfile('Ana'), null, true);
        $this->world->listeners->failsOn = SpeakerUpdated::class;

        try {
            $this->world->space->saveProfile($this->token, new SpeakerProfile('Pseudonym'), null, false);
            self::fail('The listener did not fail.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame('A listener failed.', $runtimeException->getMessage());
        }

        $speaker = $this->world->speakers->get($this->ana);
        self::assertSame(['Pseudonym', false], [$speaker->name(), $speaker->isPublished()]);
    }

    /**
     * The application allows fewer messages than were sent.
     */
    public function testNoMessageIsLeft(): void
    {
        $talk = $this->world->talk($this->ana)->id;
        $this->world->messages->send($talk, $this->ana, 'Hello', 'Come early.');
        $this->world->messages->send($talk, $this->ana, 'Hello', 'Come early.');

        foreach ([1 => 0, 2 => 0, 3 => 1] as $perTalk => $left) {
            $messages = new AttendeeMessages($this->world->messageRows, $this->world->clock, $this->world->registrations, $this->world->bus, perTalk: $perTalk);
            $space = new SpeakerSpace($this->world->links, $this->world->speakers, $this->world->events, $this->world->speakerRows, $this->world->talkRows, $this->world->slides, $this->world->feedbackRows, $this->world->messageRows, $messages, $this->world->clock);
            self::assertSame($left, $space->view($this->token)?->talks[0]->messagesLeft);
        }
    }

    public function testTheTalkAndTheAvailabilityCloseWithTheEvent(): void
    {
        $talk = $this->world->talk($this->ana)->id;
        $this->world->listeners->forget();
        $this->world->space->rewriteTalk($this->token, strtoupper($talk), 'Atlas', 'Drawn', 1);
        $this->world->space->giveAvailability($this->token, World::windows('2027-04-10 09:00', '2027-04-10 12:00'));
        self::assertEquals(new TalkUpdated($talk), $this->world->listeners->heard()[0]);
        self::assertSame(['10 09:00-12:00'], World::shown($this->world->space->view($this->token)->availability ?? World::windows()));
        self::assertRefused(Refusal::Stale, fn () => $this->world->space->rewriteTalk($this->token, $talk, 'Mine', null, 1));
        self::assertSame('Atlas', $this->world->talks->get($talk)->title());

        $this->world->clock->modify('2027-04-10 13:00:00');
        self::assertRefused(Refusal::Closed, fn () => $this->world->space->rewriteTalk($this->token, $talk, 'Late', null, 2));
        self::assertRefused(Refusal::Closed, fn () => $this->world->space->giveAvailability($this->token, null));
        $this->world->space->saveProfile($this->token, new SpeakerProfile('Still'), null, false);
        $this->world->space->addSlidesAddress($this->token, $talk, 'Deck', 'https://example.org/deck', SlidesAudience::Everyone);
        self::assertSame('Atlas', $this->world->talks->get($talk)->title());
    }

    public function testTheSlidesAndTheMessagesOfTheirTalk(): void
    {
        $talk = $this->world->talk($this->ana)->id;
        $address = $this->world->space->addSlidesAddress($this->token, $talk, 'Deck', 'https://example.org/deck', SlidesAudience::Everyone);
        $file = $this->world->space->addSlidesFile($this->token, $talk, 'File', $this->world->file(), SlidesAudience::Everyone);
        self::assertSame([SlidesAudience::Everyone, SlidesAudience::Everyone], [$address->audience, $file->audience]);
        self::assertSame($file->id, $this->world->space->slides($this->token, $file->id)->id);
        self::assertNotFound('slides', fn (): mixed => $this->world->space->slides($this->token, 'unknown'));
        $this->world->space->removeSlides($this->token, $talk, $file->id);
        self::assertSame([], $this->world->files());

        $this->world->space->messageAttendees($this->token, $talk, 'Hello', 'Come early.');
        self::assertSame($this->ana, $this->world->messageRows->ofSpeaker($this->ana)[0]->speaker);
    }

    /**
     * Each action on a talk that is not theirs: of another speaker, theirs at another event, and none.
     *
     * @param Closure(SpeakerSpace, string, string, string): mixed $action
     */
    #[DataProvider('actions')]
    public function testATalkThatIsNotTheirsIsNotFound(Closure $action): void
    {
        $ben = $this->world->speaker('Ben', 'spring')->id;
        $this->world->event('autumn');
        $this->world->events->invite('autumn', $this->ana);

        $theirs = $this->world->talk($ben)->id;
        $elsewhere = $this->world->talks->create('autumn', 'Elsewhere', null, [$this->ana])->id;

        foreach ([$theirs, $elsewhere] as $talk) {
            $slides = $this->world->slides->addAddress($talk, 'Deck', 'https://example.org/deck')->id;
            self::assertNotFound('talk', fn (): mixed => $action($this->world->space, $this->token, $talk, $slides));
        }

        self::assertSame([1, 1], array_map(\count(...), array_values($this->world->talkRows->slidesOf([$theirs, $elsewhere]))));
        self::assertSame(['Maps', []], [$this->world->talks->get($theirs)->title(), $this->world->bus->messages]);
    }

    /**
     * @return iterable<string, array{Closure(SpeakerSpace, string, string, string): mixed}>
     */
    public static function actions(): iterable
    {
        yield 'rewrite' => [static fn (SpeakerSpace $space, string $token, string $talk) => $space->rewriteTalk($token, $talk, 'Stolen', null, 1)];
        yield 'add an address' => [static fn (SpeakerSpace $space, string $token, string $talk): mixed => $space->addSlidesAddress($token, $talk, 'x', 'https://example.org/x', SlidesAudience::Everyone)];
        yield 'add a file' => [static fn (SpeakerSpace $space, string $token, string $talk): mixed => $space->addSlidesFile($token, $talk, 'x', __FILE__, SlidesAudience::Everyone)];
        yield 'remove slides' => [static fn (SpeakerSpace $space, string $token, string $talk, string $slides) => $space->removeSlides($token, $talk, $slides)];
        yield 'read slides' => [static fn (SpeakerSpace $space, string $token, string $talk, string $slides): mixed => $space->slides($token, $slides)];
        yield 'write to the attendees' => [static fn (SpeakerSpace $space, string $token, string $talk) => $space->messageAttendees($token, $talk, 'x', 'x')];
    }
}
