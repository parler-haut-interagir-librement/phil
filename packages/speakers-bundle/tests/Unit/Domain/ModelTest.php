<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Tests\Unit\Domain;

use DateTimeZone;
use Phil\Resource\ResourceReference;
use Phil\SpeakersBundle\Domain\Enum\Refusal;
use Phil\SpeakersBundle\Domain\Enum\SlidesAudience;
use Phil\SpeakersBundle\Domain\Model\AttendeeMessage;
use Phil\SpeakersBundle\Domain\Model\Feedback;
use Phil\SpeakersBundle\Domain\Model\MessageDelivery;
use Phil\SpeakersBundle\Domain\Model\Participation;
use Phil\SpeakersBundle\Domain\Model\RoomNote;
use Phil\SpeakersBundle\Domain\Model\Slides;
use Phil\SpeakersBundle\Domain\Model\Speaker;
use Phil\SpeakersBundle\Domain\Model\SpeakerEvent;
use Phil\SpeakersBundle\Domain\Model\Talk;
use Phil\SpeakersBundle\Domain\Model\TalkSpeaker;
use Phil\SpeakersBundle\Domain\ValueObject\AvailabilityWindows;
use Phil\SpeakersBundle\Domain\ValueObject\ProfileLink;
use Phil\SpeakersBundle\Domain\ValueObject\SpeakerProfile;
use Phil\SpeakersBundle\Tests\Unit\Fixture\Refused;
use Phil\SpeakersBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(AttendeeMessage::class)]
#[CoversClass(Feedback::class)]
#[CoversClass(MessageDelivery::class)]
#[CoversClass(TalkSpeaker::class)]
#[CoversClass(Participation::class)]
#[CoversClass(ProfileLink::class)]
#[CoversClass(RoomNote::class)]
#[CoversClass(Slides::class)]
#[CoversClass(Speaker::class)]
#[CoversClass(SpeakerEvent::class)]
#[CoversClass(SpeakerProfile::class)]
#[CoversClass(Talk::class)]
final class ModelTest extends TestCase
{
    use Refused;

    private const string ID = '0192d3a4-5b6c-7def-8123-456789abcdef';

    #[DataProvider('addressesRefused')]
    public function testAnAddressRefused(string $url): void
    {
        self::assertRefused(Refusal::Link, static fn (): string => ProfileLink::address($url));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function addressesRefused(): iterable
    {
        yield 'nothing' => [''];
        yield 'a script' => ['javascript:alert(1)'];
        yield 'data' => ['data:text/html,x'];
        yield 'a local name' => ['http://localhost/'];
        yield 'an IP address' => ['http://127.0.0.1/'];
        yield 'one character past the column' => ['https://example.org/'.str_repeat('a', 2029)];
    }

    public function testALinkIsCanonical(): void
    {
        $link = new ProfileLink('  Site ', ' https://Exemple-É.org/page ');

        self::assertSame(['Site', 'https://xn--exemple--i1a.org/page'], [$link->label, $link->url]);
        self::assertSame(2048, \strlen(ProfileLink::address('https://example.org/'.str_repeat('a', 2028))));
        self::assertSame(80, mb_strlen(new ProfileLink(str_repeat('é', 80), 'https://example.org/')->label));
        self::assertRefused(Refusal::Line, static fn (): ProfileLink => new ProfileLink(str_repeat('é', 81), 'https://example.org/'), ['%max%' => 80]);
    }

    public function testTheBoundsOfAProfile(): void
    {
        $link = new ProfileLink('Site', 'https://example.org/');
        $profile = new SpeakerProfile(str_repeat('n', 120), str_repeat('p', 40), str_repeat('h', 160), str_repeat('b', 5000), array_fill(0, 10, $link));
        self::assertSame([120, 40, 160, 5000, 10], [mb_strlen($profile->name), mb_strlen((string) $profile->pronouns), mb_strlen((string) $profile->headline), mb_strlen((string) $profile->biography), \count($profile->links)]);

        self::assertRefused(Refusal::Line, static fn (): SpeakerProfile => new SpeakerProfile(str_repeat('n', 121)), ['%max%' => 120]);
        self::assertRefused(Refusal::Line, static fn (): SpeakerProfile => new SpeakerProfile('A', str_repeat('p', 41)), ['%max%' => 40]);
        self::assertRefused(Refusal::Line, static fn (): SpeakerProfile => new SpeakerProfile('A', headline: str_repeat('h', 161)), ['%max%' => 160]);
        self::assertRefused(Refusal::Text, static fn (): SpeakerProfile => new SpeakerProfile('A', biography: str_repeat('b', 5001)), ['%max%' => 5000]);
        self::assertRefused(Refusal::TooManyLinks, static fn (): SpeakerProfile => new SpeakerProfile('A', links: array_fill(0, 11, $link)), ['%max%' => 10]);
    }

    public function testASpeakerComesBackAsWritten(): void
    {
        $profile = new SpeakerProfile('Ana', 'she/her', 'Cartographer', "Draws\nmaps.", [new ProfileLink('Site', 'https://example.org/ana')]);
        $speaker = new Speaker(self::ID, $profile, World::moment('2027-03-01 07:00'), ' Ana@Example.ORG ', ResourceReference::of('user', 'Ana'), 'fr_CA');

        self::assertEquals($profile, $speaker->profile());
        self::assertSame(['Ana', 'ana@example.org', 'user:Ana', 'fr_CA', false], [$speaker->name(), $speaker->email(), $speaker->account()?->toString(), $speaker->locale(), $speaker->isPublished()]);
        self::assertSame('2027-03-01 12:00 UTC', $speaker->createdAt()->format('Y-m-d H:i e'));

        $later = World::moment('2027-03-02 07:00');
        $speaker->publish(true, $later);
        self::assertTrue($speaker->isPublished());
        self::assertSame(['2027-03-01', '2027-03-02'], [$speaker->createdAt()->format('Y-m-d'), $speaker->updatedAt()->format('Y-m-d')]);
        $speaker->revise(new SpeakerProfile('Anna'), World::moment('2027-03-03 07:00'));
        self::assertSame('2027-03-03', $speaker->updatedAt()->format('Y-m-d'));
        $speaker->contact(null, null, null, World::moment('2027-03-04 07:00'));
        self::assertSame([null, null, null, '2027-03-04'], [$speaker->email(), $speaker->account(), $speaker->locale(), $speaker->updatedAt()->format('Y-m-d')]);
    }

    public function testAnAddressIsFoundAgainUnderOneSpelling(): void
    {
        self::assertNull(Speaker::address(null));
        self::assertNull(Speaker::address('  '));
        self::assertSame('zoe@xn--exemple--i1a.org', Speaker::address(' Zoe@Exemple-É.org '));
        $longest = str_repeat('a', 61).'@'.implode('.', array_fill(0, 3, str_repeat('b', 62))).'.org';
        self::assertSame([254, $longest], [\strlen($longest), Speaker::address($longest)]);
        // Once in ASCII, longer than an address may be.
        $wide = str_repeat('a', 60).'@'.implode('.', array_fill(0, 7, 'exemple-é-'.str_repeat('é', 10).'a')).'.org';
        self::assertRefused(Refusal::Email, static fn (): ?string => Speaker::address($wide));

        foreach (['ana', 'ana@', "ana\0@example.org", 'ana@example.org, ben@example.org', str_repeat('a', 64).'@'.implode('.', array_fill(0, 4, str_repeat('b', 60))).'.org'] as $wrong) {
            self::assertRefused(Refusal::Email, static fn (): ?string => Speaker::address($wrong));
        }
    }

    public function testARefusalChangesNothingOfASpeaker(): void
    {
        $speaker = new Speaker(self::ID, new SpeakerProfile('Ana'), World::moment('2027-03-01'), 'ana@example.org', null, 'en');

        self::assertRefused(Refusal::Email, static fn () => $speaker->contact('ana', null, 'fr', World::moment('2027-03-02')));
        self::assertRefused(Refusal::Locale, static fn () => $speaker->contact('ben@example.org', null, 'français', World::moment('2027-03-02')));
        self::assertSame(['ana@example.org', 'en', '2027-03-01'], [$speaker->email(), $speaker->locale(), $speaker->updatedAt()->format('Y-m-d')]);
    }

    public function testTheSpanOfAnEvent(): void
    {
        $start = World::moment('2027-04-10 09:00');
        $event = new SpeakerEvent('spring', ' Spring ', 'America/Toronto', $start, $start->modify('+366 days'));

        self::assertSame(['Spring', 'America/Toronto', '2027-04-10 09:00 America/Toronto'], [$event->name(), $event->timezone()->getName(), $event->span()->start->format('Y-m-d H:i e')]);
        self::assertSame(31622400, $event->span()->seconds());

        self::assertRefused(Refusal::Period, static fn (): SpeakerEvent => new SpeakerEvent('spring', 'Spring', 'UTC', $start, $start));
        self::assertRefused(Refusal::Period, static fn (): SpeakerEvent => new SpeakerEvent('spring', 'Spring', 'UTC', $start, $start->setTimestamp($start->getTimestamp() + 31622401)));
        self::assertRefused(Refusal::Line, static fn (): SpeakerEvent => new SpeakerEvent('spring', str_repeat('a', 201), 'UTC', $start, $start->modify('+1 day')), ['%max%' => 200]);
        self::assertRefused(Refusal::Identifier, static fn (): SpeakerEvent => new SpeakerEvent('spring days', 'Spring', 'UTC', $start, $start->modify('+1 day')));
        self::assertRefused(Refusal::Timezone, static fn () => $event->revise('Autumn', 'Mars/Phobos', $start, $start->modify('+1 day')));
        self::assertSame('Spring', $event->name());
    }

    public function testAnEventIsEditableUntilTheInstantItCloses(): void
    {
        $start = World::moment('2027-04-10 09:00');
        $event = new SpeakerEvent('spring', 'Spring', 'America/Toronto', $start, $start->modify('+1 day'));
        self::assertSame('2027-04-10 09:00 America/Toronto', $event->editableUntil()->format('Y-m-d H:i e'));
        self::assertTrue($event->isEditableAt($start->modify('-1 second')));
        self::assertFalse($event->isEditableAt($start));

        $event->revise('Spring', 'America/Toronto', $start, $start->modify('+1 day'), World::moment('2027-04-01 00:00'));
        self::assertSame('2027-04-01', $event->editableUntil()->format('Y-m-d'));
    }

    public function testAnAvailability(): void
    {
        $event = $this->event();
        $participation = new Participation(strtoupper(self::ID), 'spring', strtoupper(self::ID), World::moment('2027-03-01 07:00'));
        $zone = new DateTimeZone('America/Toronto');
        self::assertSame([self::ID, self::ID, 'spring', '2027-03-01 12:00'], [$participation->id, $participation->speaker, $participation->event, $participation->addedAt()->format('Y-m-d H:i')]);
        self::assertNull($participation->availability($zone));

        $participation->giveAvailability(new AvailabilityWindows([]), $event);
        self::assertTrue($participation->availability($zone)?->isEmpty());

        $participation->giveAvailability(World::windows('2027-04-10 07:00', '2027-04-10 12:00', '2027-04-11 17:00', '2027-04-12 08:00'), $event);
        self::assertSame(['10 09:00-12:00', '11 17:00-18:00'], World::shown($participation->availability($zone) ?? new AvailabilityWindows([])));

        self::assertRefused(Refusal::Window, static fn () => $participation->giveAvailability(World::windows('2027-04-10 10:00', '2027-04-10 11:00', '2027-04-12 10:00', '2027-04-12 11:00'), $event));
        self::assertCount(2, $participation->availability($zone)->intervals ?? []);
        $participation->giveAvailability(null, $event);
        self::assertNull($participation->availability($zone));
    }

    public function testAsManyWindowsAsTheBound(): void
    {
        $spans = static function (int $count): AvailabilityWindows {
            $bounds = [];

            for ($row = 0; $row < $count; ++$row) {
                $start = World::moment('2027-04-10 10:00')->getTimestamp() + 120 * $row;
                $bounds[] = '@'.$start;
                $bounds[] = '@'.($start + 60);
            }

            return World::windows(...$bounds);
        };
        $participation = new Participation(self::ID, 'spring', self::ID, World::moment('2027-03-01'));

        $participation->giveAvailability($spans(50), $this->event());
        self::assertCount(50, $participation->availability(new DateTimeZone('UTC'))->intervals ?? []);
        self::assertRefused(Refusal::TooManyWindows, fn () => $participation->giveAvailability($spans(51), $this->event()), ['%max%' => 50]);
    }

    public function testTheBiographyAndTheInvitationOfAParticipation(): void
    {
        $participation = new Participation(self::ID, 'spring', self::ID, World::moment('2027-03-01'));
        $participation->writeBiography(" For\r\nspring ");
        self::assertSame("For\nspring", $participation->biography());
        self::assertRefused(Refusal::Text, static fn () => $participation->writeBiography(str_repeat('b', 5001)), ['%max%' => 5000]);
        $participation->writeBiography('');
        self::assertNull($participation->biography());

        self::assertNull($participation->invitation());
        $participation->attachInvitation(str_repeat('0a', 16));
        self::assertSame(str_repeat('0a', 16), $participation->invitation());

        foreach (['', str_repeat('0a', 16)."\n", 'g'.str_repeat('0', 31), str_repeat('0', 33)] as $wrong) {
            self::assertRefused(Refusal::Identifier, static fn () => $participation->attachInvitation($wrong));
        }
    }

    public function testATalk(): void
    {
        $talk = new Talk(strtoupper(self::ID), 'spring', ' Maps ', " Drawn\r\nby hand ", 'session-42');
        self::assertSame([self::ID, 'spring', 'session-42', 'Maps', "Drawn\nby hand", 1, false], [$talk->id, $talk->event, $talk->reference, $talk->title(), $talk->description(), $talk->revision(), $talk->isPublished()]);
        self::assertRefused(Refusal::Identifier, static fn (): Talk => new Talk(self::ID, 'spring', 'Maps', null, 'a b'));

        $talk->rewrite('Atlas', null);
        self::assertSame(['Atlas', null, 2], [$talk->title(), $talk->description(), $talk->revision()]);
        self::assertRefused(Refusal::Line, static fn () => $talk->rewrite(str_repeat('t', 201), 'Other'), ['%max%' => 200]);
        self::assertRefused(Refusal::Text, static fn () => $talk->rewrite('Other', str_repeat('d', 10001)), ['%max%' => 10000]);
        self::assertSame(['Atlas', null, 2], [$talk->title(), $talk->description(), $talk->revision()]);
    }

    public function testTheTimeOfATalk(): void
    {
        $talk = new Talk(self::ID, 'spring', 'Maps');
        $zone = new DateTimeZone('America/Toronto');
        self::assertNull($talk->interval($zone));

        $talk->schedule(World::span('2027-04-10 10:00', '2027-04-10 11:00'), ' Room B ');
        self::assertSame(['Room B', '10:00 America/Toronto', '11:00'], [$talk->room(), $talk->interval($zone)?->start->format('H:i e'), $talk->interval($zone)?->end->format('H:i')]);
        self::assertRefused(Refusal::Line, static fn () => $talk->schedule(null, str_repeat('r', 101)), ['%max%' => 100]);
        self::assertNotNull($talk->interval($zone));

        $talk->schedule(null, null);
        self::assertSame([null, null], [$talk->room(), $talk->interval($zone)]);
        $talk->publish(true);
        self::assertTrue($talk->isPublished());
    }

    public function testAFeedback(): void
    {
        $feedback = new Feedback(self::ID, self::ID, str_repeat('a', 64), 1, null, null, World::moment('2027-04-10 12:00'));
        self::assertSame([1, null, null, '16:00'], [$feedback->rating(), $feedback->comment(), $feedback->signature(), $feedback->givenAt()->format('H:i')]);

        $feedback->change(5, ' Clear ', ' Zoé ', World::moment('2027-04-10 13:00'));
        self::assertSame([5, 'Clear', 'Zoé', '17:00'], [$feedback->rating(), $feedback->comment(), $feedback->signature(), $feedback->givenAt()->format('H:i')]);

        $later = World::moment('2027-04-10 14:00');
        self::assertRefused(Refusal::Rating, static fn () => $feedback->change(0, null, null, $later));
        self::assertRefused(Refusal::Rating, static fn () => $feedback->change(6, null, null, $later));
        self::assertRefused(Refusal::Text, static fn () => $feedback->change(2, str_repeat('c', 2001), 'Other', $later), ['%max%' => 2000]);
        self::assertRefused(Refusal::Line, static fn () => $feedback->change(2, 'Other', str_repeat('s', 121), $later), ['%max%' => 120]);
        self::assertSame([5, 'Clear', 'Zoé'], [$feedback->rating(), $feedback->comment(), $feedback->signature()]);
    }

    public function testAMessage(): void
    {
        $message = new AttendeeMessage(strtoupper(self::ID), strtoupper(self::ID), strtoupper(self::ID), "Room\r\nBcc: all@example.org", " Come\r\nearly ", World::moment('2027-04-01 08:00'));
        self::assertSame([self::ID, self::ID, self::ID, 'Room Bcc: all@example.org', "Come\nearly", '12:00'], [$message->id, $message->talk, $message->speaker, $message->subject, $message->body, $message->sentAt->format('H:i')]);

        self::assertRefused(Refusal::Line, static fn (): AttendeeMessage => new AttendeeMessage(self::ID, self::ID, self::ID, '', 'Body', World::moment('2027-04-01')), ['%max%' => 150]);
        self::assertRefused(Refusal::Text, static fn (): AttendeeMessage => new AttendeeMessage(self::ID, self::ID, self::ID, 'Subject', ' ', World::moment('2027-04-01')), ['%max%' => 5000]);
    }

    public function testSlides(): void
    {
        $now = World::moment('2027-04-01 08:00');
        $address = Slides::at(strtoupper(self::ID), strtoupper(self::ID), ' Deck ', 'https://example.org/deck', SlidesAudience::Everyone, $now);
        self::assertSame([self::ID, self::ID, 'Deck', 'https://example.org/deck', null, null, null, SlidesAudience::Everyone, '12:00'], [$address->id, $address->talk, $address->label, $address->url, $address->file, $address->mimeType, $address->size, $address->audience, $address->addedAt->format('H:i')]);

        $file = Slides::file(strtoupper(self::ID), strtoupper(self::ID), ' Deck ', 'key', 'application/pdf', 12, SlidesAudience::Speakers, $now);
        self::assertSame([self::ID, self::ID, 'Deck', null, 'key', 'application/pdf', 12, SlidesAudience::Speakers, '12:00'], [$file->id, $file->talk, $file->label, $file->url, $file->file, $file->mimeType, $file->size, $file->audience, $file->addedAt->format('H:i')]);
        self::assertRefused(Refusal::Line, static fn (): Slides => Slides::file(self::ID, self::ID, str_repeat('l', 121), 'key', 'application/pdf', 12, SlidesAudience::Speakers, $now), ['%max%' => 120]);
    }

    public function testARoomNote(): void
    {
        $note = new RoomNote('spring', ' Room B ', ' The door on the left ');
        self::assertSame(['Room B', 'The door on the left'], [$note->room, $note->note()]);
        self::assertRefused(Refusal::Text, static fn () => $note->rewrite(str_repeat('n', 2001)), ['%max%' => 2000]);
        $note->rewrite(' ');
        self::assertSame('', $note->note());
        self::assertRefused(Refusal::Line, static fn (): RoomNote => new RoomNote('spring', '', 'x'), ['%max%' => 100]);
        self::assertRefused(Refusal::Identifier, static fn (): RoomNote => new RoomNote('', 'Room B', 'x'));
    }

    /**
     * The columns of what is written once, as the migrations create them.
     */
    public function testTheColumns(): void
    {
        $now = World::moment('2027-04-10 12:00');
        $id = '01a2b4cf-0000-7000-8000-000000000001';
        $entityManager = World::inMemory()->entityManager;
        $columns = [];

        foreach ([
            new MessageDelivery($id, str_repeat('a', 64), $now),
            new Feedback($id, $id, str_repeat('a', 64), 3, null, null, $now),
            new AttendeeMessage($id, $id, $id, 'Hello', 'Text', $now),
            Slides::at($id, $id, 'Deck', 'https://example.org/deck', SlidesAudience::Everyone, $now),
            new TalkSpeaker($id, $id, 0),
        ] as $row) {
            $metadata = $entityManager->getClassMetadata($row::class);

            foreach ($metadata->fieldMappings as $mapping) {
                $columns[] = substr($metadata->getTableName(), 14).'.'.$mapping->columnName.': '.trim($mapping->type.' '.$mapping->length.(true === ($mapping->options['fixed'] ?? null) ? ' fixed' : '').(true === $mapping->nullable ? ' null' : ''));
            }
        }

        sort($columns);
        self::assertSame([
            'delivery.attendee: string 64 fixed',
            'delivery.claimed_at: datetime_utc_immutable',
            'delivery.message_id: string 36 fixed',
            'feedback.author: string 64 fixed',
            'feedback.comment: text  null',
            'feedback.given_at: datetime_utc_immutable',
            'feedback.id: string 36 fixed',
            'feedback.rating: smallint',
            'feedback.signature: string 120 null',
            'feedback.talk_id: string 36 fixed',
            'message.body: text',
            'message.id: string 36 fixed',
            'message.sent_at: datetime_utc_immutable',
            'message.speaker_id: string 36 fixed',
            'message.subject: string 150',
            'message.talk_id: string 36 fixed',
            'slides.added_at: datetime_utc_immutable',
            'slides.audience: string 16',
            'slides.file: string 100 null',
            'slides.id: string 36 fixed',
            'slides.label: string 120',
            'slides.mime_type: string 100 null',
            'slides.size: integer  null',
            'slides.talk_id: string 36 fixed',
            'slides.url: string 2048 null',
            'talk_speaker.place: smallint',
            'talk_speaker.speaker_id: string 36 fixed',
            'talk_speaker.talk_id: string 36 fixed',
        ], $columns);
    }

    private function event(): SpeakerEvent
    {
        return new SpeakerEvent('spring', 'Spring', 'America/Toronto', World::moment('2027-04-10 09:00'), World::moment('2027-04-11 18:00'));
    }
}
