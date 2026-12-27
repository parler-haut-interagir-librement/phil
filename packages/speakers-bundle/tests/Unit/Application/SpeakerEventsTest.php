<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Tests\Unit\Application;

use Override;
use Phil\SpeakersBundle\Application\Attendee;
use Phil\SpeakersBundle\Application\SpeakerEvents;
use Phil\SpeakersBundle\Domain\Enum\Refusal;
use Phil\SpeakersBundle\Domain\Event\AvailabilityGiven;
use Phil\SpeakersBundle\Domain\Event\EventRemoved;
use Phil\SpeakersBundle\Domain\Event\TalkRemoved;
use Phil\SpeakersBundle\Domain\Model\AttendeeMessage;
use Phil\SpeakersBundle\Domain\Model\MessageDelivery;
use Phil\SpeakersBundle\Domain\Model\Participation;
use Phil\SpeakersBundle\Domain\Model\RoomNote;
use Phil\SpeakersBundle\Domain\Model\Slides;
use Phil\SpeakersBundle\Domain\Model\Speaker;
use Phil\SpeakersBundle\Domain\Model\SpeakerEvent;
use Phil\SpeakersBundle\Domain\Model\Talk;
use Phil\SpeakersBundle\Domain\Model\TalkSpeaker;
use Phil\SpeakersBundle\Domain\ValueObject\EventRemains;
use Phil\SpeakersBundle\Domain\ValueObject\SpeakerProfile;
use Phil\SpeakersBundle\Infrastructure\Doctrine\DoctrineParticipationRepository;
use Phil\SpeakersBundle\Infrastructure\Doctrine\DoctrineSpeakerEventRepository;
use Phil\SpeakersBundle\Infrastructure\Doctrine\HeldRows;
use Phil\SpeakersBundle\Tests\Unit\Fixture\Refused;
use Phil\SpeakersBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(SpeakerEvents::class)]
#[CoversClass(DoctrineSpeakerEventRepository::class)]
#[CoversClass(DoctrineParticipationRepository::class)]
#[CoversClass(HeldRows::class)]
#[CoversClass(EventRemains::class)]
#[CoversClass(EventRemoved::class)]
#[CoversClass(TalkRemoved::class)]
#[CoversClass(AvailabilityGiven::class)]
final class SpeakerEventsTest extends TestCase
{
    use Refused;

    private World $world;

    #[Override]
    protected function setUp(): void
    {
        $this->world = World::inMemory();
        $this->world->event();
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->world->removeFiles();
    }

    public function testAnEventIsDeclaredThenChanged(): void
    {
        $events = $this->world->events;
        $changed = $events->save('spring', 'Other', 'UTC', World::moment('2027-05-10 09:00'), World::moment('2027-05-11 18:00'), World::moment('2027-05-01 00:00'));

        self::assertSame(['Other', 'UTC', '2027-05-01'], [$changed->name(), $events->get('spring')->timezone()->getName(), $events->get('spring')->editableUntil()->format('Y-m-d')]);
        self::assertCount(1, $this->world->eventRows->many(['spring', 'unknown', "spring\0"]));
        self::assertNotFound('event', static fn (): SpeakerEvent => $events->get('unknown'));
        self::assertNotFound('event', static fn (): SpeakerEvent => $events->get("spring\0"));
        self::assertRefused(Refusal::Identifier, static fn (): SpeakerEvent => $events->save('a b', 'Other', 'UTC', World::moment('2027-05-10'), World::moment('2027-05-11')));
    }

    public function testAnInvitationKeepsWhatWasGiven(): void
    {
        $events = $this->world->events;
        $ana = $this->world->speaker();
        $first = $events->invite('spring', strtoupper($ana->id));
        $events->writeBiography('spring', $ana->id, 'For spring');
        $this->world->clock->modify('+1 day');
        $again = $events->invite('spring', $ana->id);

        self::assertSame([$first->id, 'For spring', '2027-03-01'], [$again->id, $again->biography(), $again->addedAt()->format('Y-m-d')]);
        self::assertCount(1, $events->participations('spring'));
        self::assertNotFound('event', static fn (): Participation => $events->invite('unknown', $ana->id));
        self::assertNotFound('speaker', static fn (): Participation => $events->invite('spring', 'unknown'));
        self::assertNotFound('event', fn (): Participation => $this->world->participationRows->add(new Participation($first->id, 'gone', $ana->id, $this->world->clock->now())));
    }

    public function testWhatASpeakerGivesToAnEvent(): void
    {
        $events = $this->world->events;
        $ana = $this->world->speaker('Ana', 'spring');
        $this->world->listeners->forget();

        $events->giveAvailability('spring', strtoupper($ana->id), World::windows('2027-04-10 10:00', '2027-04-10 12:00'));
        self::assertEquals([new AvailabilityGiven('spring', $ana->id)], $this->world->listeners->heard());
        self::assertSame(['10 10:00-12:00'], World::shown($events->participations('spring')[0]->availability($events->get('spring')->timezone()) ?? World::windows()));

        self::assertRefused(Refusal::Window, static fn () => $events->giveAvailability('spring', $ana->id, World::windows('2027-05-10 10:00', '2027-05-10 12:00')));
        self::assertNotFound('event', static fn () => $events->giveAvailability('unknown', $ana->id, null));
        self::assertNotFound('event', static fn (): Participation => $events->invite('unknown', 'unknown'));
        self::assertNotFound('participation', static fn () => $events->giveAvailability('spring', 'unknown', null));
        self::assertNotFound('participation', static fn () => $events->writeBiography('spring', 'unknown', null));
        self::assertCount(1, $this->world->listeners->heard());
    }

    public function testAWithdrawalTakesTheNameOffTheTalksOfThatEventAlone(): void
    {
        $this->world->event('autumn');
        $ana = $this->world->speaker('Ana', 'spring', 'autumn');
        $spring = $this->world->talk($ana->id);
        $autumn = $this->world->talks->create('autumn', 'Maps', null, [$ana->id]);
        $token = $this->world->token($ana->id);

        self::assertTrue($this->world->events->withdraw('spring', strtoupper($ana->id)));

        self::assertSame([$autumn->id => [$ana->id]], $this->world->talkRows->speakers([$spring->id, $autumn->id]));
        self::assertNull($this->world->links->open($token));
        self::assertSame([], $this->world->events->participations('spring'));
        self::assertCount(1, $this->world->events->participations('autumn'));
        self::assertFalse($this->world->events->withdraw('spring', $ana->id));
        self::assertFalse($this->world->events->withdraw("autumn\0", $ana->id));
    }

    public function testAWithdrawalClosesTheInvitation(): void
    {
        $ana = $this->world->speaker('Ana', 'spring');
        $invitation = $this->world->links->issue('spring', $ana->id)->invitation->id;
        $this->world->events->withdraw('spring', $ana->id);

        self::assertNotNull($this->world->invitations->get($invitation)?->revokedAt);
    }

    public function testAnEventIsRemovedWithAllItHoldsAndNothingElse(): void
    {
        $this->world->event('autumn');
        $ana = $this->world->speaker('Ana', 'spring', 'autumn');
        $ben = $this->world->speaker('Ben', 'spring');
        [$first, $second] = [$this->world->talk($ana->id, $ben->id), $this->world->talk($ben->id)];
        $kept = $this->world->talks->create('autumn', 'Maps', null, [$ana->id]);
        $invitation = $this->world->links->issue('spring', $ana->id)->invitation->id;
        $keptToken = $this->world->token($ana->id, 'autumn');

        foreach ([$first, $second, $kept] as $talk) {
            $this->world->slides->addFile($talk->id, 'Deck', $this->world->file());
            $message = $this->world->messages->send($talk->id, $ana->id, 'Hello', 'Come early.');
            $this->world->messageRows->claim($message->id, 'zoe', $this->world->clock->now());
        }

        $this->world->talks->noteRoom('spring', 'Room B', 'Left door');
        $this->world->talks->noteRoom('autumn', 'Room B', 'Right door');
        $this->world->clock->modify('2027-04-10 16:00');
        $this->world->registrations->people = [new Attendee('zoe', 'Zoé')];
        $this->world->feedback->give($first->id, 'zoe', 5);
        $this->world->listeners->forget();
        self::assertCount(3, $this->world->files());

        self::assertTrue($this->world->events->remove('spring'));

        self::assertEqualsCanonicalizing([new TalkRemoved($first->id), new TalkRemoved($second->id), new EventRemoved('spring')], $this->world->listeners->heard());
        self::assertEquals(new EventRemoved('spring'), $this->world->listeners->heard()[2]);
        self::assertNull($this->world->eventRows->get('spring'));
        self::assertNotNull($this->world->invitations->get($invitation)?->revokedAt);
        self::assertCount(1, $this->world->files());
        self::assertSame([], $this->world->feedback->ofPerson('zoe'));
        self::assertNotNull($this->world->speakerRows->get($ana->id));

        foreach ([SpeakerEvent::class, Participation::class, RoomNote::class, Talk::class, TalkSpeaker::class, Slides::class, AttendeeMessage::class, MessageDelivery::class] as $class) {
            self::assertSame(1, $this->world->entityManager->getRepository($class)->count(), $class);
        }

        self::assertNotNull($this->world->links->open($keptToken));
        self::assertFalse($this->world->events->remove('spring'));
        self::assertFalse($this->world->events->remove("autumn\0"));
        self::assertCount(3, $this->world->listeners->heard());
    }

    /**
     * A listener that fails leaves nothing behind: the rows, the files and the links are gone before the first event.
     */
    public function testAListenerThatFailsLeavesNoFileOfTheEventRemoved(): void
    {
        $ana = $this->world->speaker('Ana', 'spring');
        $talk = $this->world->talk($ana->id);
        $this->world->slides->addFile($talk->id, 'Deck', $this->world->file());
        $token = $this->world->token($ana->id);
        $this->world->listeners->failsOn = TalkRemoved::class;

        try {
            $this->world->events->remove('spring');
            self::fail('The listener did not fail.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame('A listener failed.', $runtimeException->getMessage());
        }

        self::assertSame([], $this->world->files());
        self::assertNull($this->world->links->open($token));
        self::assertNull($this->world->eventRows->get('spring'));
    }

    public function testAnEventRemovedWithoutTheLinks(): void
    {
        $world = $this->world;
        $events = new SpeakerEvents($world->eventRows, $world->participationRows, $world->speakerRows, $world->talkRows, $world->clock, $world->slides);
        $ana = $world->speaker('Ana', 'spring');
        $world->talk($ana->id);
        $world->token($ana->id);

        self::assertTrue($events->remove('spring'));
        self::assertNull($world->eventRows->get('spring'));
    }

    /**
     * Added or changed by another request between the read and the write: nothing of this one is kept, and nothing the
     * caller has yet to flush is lost.
     */
    public function testAnEventAnotherRequestSavedMeanwhileIsRefused(): void
    {
        $rows = $this->world->eventRows;
        $connection = $this->world->connection;
        $pending = new Speaker('0195d5a0-0000-7000-8000-000000000001', new SpeakerProfile('Ana'), $this->world->clock->now());
        $this->world->entityManager->persist($pending);

        $late = new SpeakerEvent('spring', 'Late', 'UTC', World::moment('2027-07-10 09:00'), World::moment('2027-07-11 18:00'));
        self::assertRefused(Refusal::EventBusy, static fn (): SpeakerEvent => $rows->add($late));
        self::assertSame([true, 'Spring Days', 0], [$this->world->entityManager->isOpen(), $rows->get('spring')?->name(), $this->world->count('phil_speakers_speaker')]);

        foreach (["name = 'Theirs'", "timezone = 'UTC'", "starts_at = '2027-04-10 08:00:00'", "ends_at = '2027-04-12 08:00:00'", "editable_until = '2027-04-01 08:00:00'"] as $theirs) {
            $read = $rows->get('spring');
            self::assertNotNull($read);
            $connection->executeStatement('UPDATE phil_speakers_event SET '.$theirs);
            self::assertRefused(Refusal::EventBusy, static fn (): SpeakerEvent => $rows->change($read, static fn (SpeakerEvent $one) => $one->revise('Mine', 'UTC', $one->span()->start, $one->span()->end)));
            self::assertSame(1, $this->world->count('phil_speakers_event WHERE '.$theirs));
        }

        $read = $rows->get('spring');
        self::assertNotNull($read);
        $connection->executeStatement('DELETE FROM phil_speakers_event');
        self::assertRefused(Refusal::EventBusy, static fn (): SpeakerEvent => $rows->change($read, static fn (SpeakerEvent $one) => $one->revise('Mine', 'UTC', $one->span()->start, $one->span()->end)));
        self::assertSame(0, $this->world->count('phil_speakers_event'));

        $this->world->event();
        self::assertSame('Spring Days', $rows->get('spring')?->name());
        $this->world->entityManager->flush();
        self::assertSame(1, $this->world->count('phil_speakers_speaker'));
    }

    /**
     * Removed by another request as soon as it was added.
     */
    public function testAnEventGoneAsSoonAsItIsAddedIsRefused(): void
    {
        $this->world->connection->executeStatement("CREATE TRIGGER gone AFTER INSERT ON phil_speakers_event BEGIN DELETE FROM phil_speakers_event WHERE id = 'summer'; END");
        self::assertRefused(Refusal::EventBusy, fn () => $this->world->event('summer'));
    }
}
