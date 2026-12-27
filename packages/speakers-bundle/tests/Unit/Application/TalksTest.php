<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Tests\Unit\Application;

use Override;
use Phil\SpeakersBundle\Application\Attendee;
use Phil\SpeakersBundle\Application\Talks;
use Phil\SpeakersBundle\Domain\Enum\Refusal;
use Phil\SpeakersBundle\Domain\Event\TalkRemoved;
use Phil\SpeakersBundle\Domain\Event\TalkUpdated;
use Phil\SpeakersBundle\Domain\Model\MessageDelivery;
use Phil\SpeakersBundle\Domain\Model\RoomNote;
use Phil\SpeakersBundle\Domain\Model\Talk;
use Phil\SpeakersBundle\Domain\Model\TalkSpeaker;
use Phil\SpeakersBundle\Infrastructure\Doctrine\DoctrineTalkRepository;
use Phil\SpeakersBundle\Infrastructure\Doctrine\HeldRows;
use Phil\SpeakersBundle\Tests\Unit\Fixture\Refused;
use Phil\SpeakersBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Talks::class)]
#[CoversClass(DoctrineTalkRepository::class)]
#[CoversClass(HeldRows::class)]
#[CoversClass(TalkSpeaker::class)]
#[CoversClass(TalkUpdated::class)]
#[CoversClass(TalkRemoved::class)]
final class TalksTest extends TestCase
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

    public function testATalkIsCreatedAndChanged(): void
    {
        $talks = $this->world->talks;
        [$ana, $ben] = [$this->world->speaker('Ana', 'spring'), $this->world->speaker('Ben', 'spring')];
        $this->world->listeners->forget();
        $talk = $talks->create('spring', 'Maps', 'By hand', [strtoupper($ben->id), $ana->id, $ben->id], 'session-42');

        self::assertSame(['Maps', 'By hand', 'session-42'], [$talks->get($talk->id)->title(), $talk->description(), $talk->reference]);
        self::assertSame([$talk->id => [$ben->id, $ana->id]], $this->world->talkRows->speakers([$talk->id]));

        self::assertSame('Atlas', $talks->rewrite($talk->id, 'Atlas', null)->title());
        self::assertSame('Room B', $talks->schedule(strtoupper($talk->id), World::span('2027-04-10 09:00', '2027-04-11 18:00'), 'Room B')->room());
        self::assertTrue($talks->publish($talk->id, true)->isPublished());
        $talks->assign($talk->id, [$ana->id, $ben->id]);
        self::assertSame([$talk->id => [$ana->id, $ben->id]], $this->world->talkRows->speakers([$talk->id]));
        $talks->assign($talk->id, []);
        self::assertSame([], $this->world->talkRows->speakers([$talk->id]));
        self::assertEquals(array_fill(0, 6, new TalkUpdated($talk->id)), $this->world->listeners->heard());
    }

    public function testWhatIsRefused(): void
    {
        $talks = $this->world->talks;
        $ana = $this->world->speaker('Ana');
        $talk = $talks->create('spring', 'Maps');

        self::assertNotFound('event', static fn (): Talk => $talks->create('unknown', 'Maps'));
        self::assertNotFound('event', fn () => $this->world->talkRows->add(new Talk($ana->id, 'gone', 'Maps'), []));
        self::assertNotFound('talk', static fn (): Talk => $talks->get('unknown'));
        self::assertNotFound('talk', static fn (): Talk => $talks->get($talk->id."\0"));
        self::assertNotFound('talk', static fn () => $talks->assign('unknown', []));
        self::assertRefused(Refusal::NotInvited, static fn () => $talks->assign($talk->id, [$ana->id]));
        self::assertRefused(Refusal::NotInvited, static fn (): Talk => $talks->create('spring', 'Maps', null, [$ana->id]));
        self::assertRefused(Refusal::Window, static fn (): Talk => $talks->schedule($talk->id, World::span('2027-04-10 08:59', '2027-04-10 10:00')));
        self::assertRefused(Refusal::TooManySpeakers, static fn () => $talks->assign($talk->id, array_map(strval(...), range(1, 21))), ['%max%' => 20]);
        self::assertRefused(Refusal::NotInvited, static fn () => $talks->assign($talk->id, array_map(strval(...), range(1, 20))));
    }

    public function testATalkOfNoEvent(): void
    {
        $talks = $this->world->talks;
        $talk = $this->world->talk()->id;
        self::assertNotFound('event', static fn (): Talk => $talks->create('unknown', 'Maps', null, ['unknown']));
        self::assertNotFound('event', static fn () => $talks->noteRoom('unknown', 'Room B', ''));
        $this->world->connection->executeStatement('DELETE FROM phil_speakers_event');
        self::assertNotFound('event', static fn (): Talk => $talks->schedule($talk, World::span('2027-04-10 10:00', '2027-04-10 11:00')));
    }

    public function testThePlacesOfTheSpeakers(): void
    {
        $ana = $this->world->speaker('Ana', 'spring')->id;
        $ben = $this->world->speaker('Ben', 'spring')->id;
        $this->world->talks->create('spring', 'Maps', null, [$ana, strtoupper($ana), $ben]);
        self::assertSame([$ana => 0, $ben => 1], $this->world->connection->fetchAllKeyValue('SELECT speaker_id, place FROM phil_speakers_talk_speaker ORDER BY place'));
    }

    public function testTheTalksOfAnEventByTimeThoseWithoutOneLast(): void
    {
        $talks = $this->world->talks;
        $ids = [];

        foreach (['Zebra' => null, 'Atlas' => null, 'Late' => '15:00', 'Beta' => '10:00', 'Alpha' => '10:00'] as $title => $hour) {
            $talk = $talks->create('spring', $title);
            $talks->schedule($talk->id, null === $hour ? null : World::span('2027-04-10 '.$hour, '2027-04-10 16:00'));
            $ids[$title] = $talk->id;
        }

        self::assertSame(['Alpha', 'Beta', 'Late', 'Atlas', 'Zebra'], array_map(static fn (Talk $one): string => $one->title(), $talks->ofEvent('spring')));
        self::assertSame([], $talks->ofEvent("spring\0"));
        self::assertCount(5, $ids);
    }

    public function testATalkIsRemovedWithAllItHoldsAndNothingElse(): void
    {
        $world = $this->world;
        $ana = $world->speaker('Ana', 'spring');
        [$talk, $other] = [$world->talk($ana->id), $world->talk($ana->id)];
        $world->registrations->people = [new Attendee('zoe', 'Zoé')];

        foreach ([$talk, $other] as $one) {
            $world->slides->addFile($one->id, 'Deck', $world->file());
            $message = $world->messages->send($one->id, $ana->id, 'Hello', 'Come early.');
            $world->messageRows->claim($message->id, 'zoe', $world->clock->now());
        }

        $world->clock->modify('2027-04-10 16:00');
        $world->feedback->give($talk->id, 'zoe', 5);
        $world->feedback->give($other->id, 'zoe', 4);
        $world->listeners->forget();

        self::assertTrue($world->talks->remove(strtoupper($talk->id)));

        self::assertEquals([new TalkRemoved($talk->id)], $world->listeners->heard());
        self::assertCount(1, $world->files());
        self::assertSame([$other->id => [$ana->id]], $world->talkRows->speakers([$talk->id, $other->id]));
        self::assertSame([$other->id], array_keys($world->talkRows->slidesOf([$talk->id, $other->id])));
        self::assertSame([$other->id => 1], $world->messageRows->counts([$talk->id, $other->id]));
        self::assertSame(1, $world->entityManager->getRepository(MessageDelivery::class)->count());
        self::assertCount(1, $world->feedback->ofPerson('zoe'));
        self::assertNull($world->talkRows->get($talk->id));
        self::assertFalse($world->talks->remove($talk->id));
        self::assertFalse($world->talks->remove($other->id."\0"));
        self::assertCount(1, $world->listeners->heard());
    }

    public function testTheNoteOfARoom(): void
    {
        $world = $this->world;
        $world->talks->noteRoom('spring', ' Room B ', 'Left door');
        $world->talks->noteRoom('spring', 'room b', 'Other room');
        $world->talks->noteRoom('spring', 'Room B', 'Right door');
        self::assertSame(['Room B' => 'Right door', 'room b' => 'Other room'], $this->notes());

        $world->talks->noteRoom('spring', 'Room B', ' ');
        $world->talks->noteRoom('spring', 'Unknown', '');
        self::assertSame(['room b' => 'Other room'], $this->notes());
        self::assertNotFound('event', static fn () => $world->talks->noteRoom('unknown', 'Room B', 'x'));
    }

    /**
     * @return array<array-key, string>
     */
    private function notes(): array
    {
        $this->world->entityManager->clear();
        $notes = array_map(static fn (RoomNote $one): string => $one->note(), $this->world->talkRows->roomNotes('spring'));
        ksort($notes);

        return $notes;
    }
}
