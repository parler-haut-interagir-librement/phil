<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Tests\Unit\Fixture;

use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\ORM\Events;
use Override;
use Phil\Resource\ResourceReference;
use Phil\SpeakersBundle\Application\Attendee;
use Phil\SpeakersBundle\Domain\Enum\Refusal;
use Phil\SpeakersBundle\Domain\Enum\SlidesAudience;
use Phil\SpeakersBundle\Domain\Model\AttendeeMessage;
use Phil\SpeakersBundle\Domain\Model\Feedback;
use Phil\SpeakersBundle\Domain\Model\RoomNote;
use Phil\SpeakersBundle\Domain\Model\Slides;
use Phil\SpeakersBundle\Domain\Model\Speaker;
use Phil\SpeakersBundle\Domain\Model\Talk;
use Phil\SpeakersBundle\Domain\Model\TalkSpeaker;
use Phil\SpeakersBundle\Domain\ValueObject\SpeakerProfile;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/**
 * What the services do not show of the repositories: keys written another way, orders, and what another request
 * changed. The unit suite goes over it with SQLite, the integration suite with MySQL and PostgreSQL.
 */
abstract class RepositoryContract extends TestCase
{
    use Refused;

    protected World $world;

    #[Override]
    protected function setUp(): void
    {
        $this->world = $this->world();
        $this->world->event();
    }

    /**
     * The bundle on a database that has its tables, empty.
     */
    abstract protected function world(): World;

    /**
     * What is no key of the bundle finds nothing, and never reaches the server.
     */
    public function testWhatIsNoKeyFindsNothing(): void
    {
        $ana = $this->world->speaker('Ana', 'spring')->id;
        $talk = $this->world->talk($ana)->id;
        $this->world->slides->addAddress($talk, 'Deck', 'https://example.org/deck');
        $this->world->messages->send($talk, $ana, 'Hello', 'Come early.');

        foreach (["\0", "\xff", ''] as $end) {
            [$speaker, $event, $of] = '' === $end ? ['', '', ''] : [$ana.$end, 'spring'.$end, $talk.$end];
            self::assertSame([null, [], false], [$this->world->speakerRows->get($speaker), $this->world->speakerRows->many([$speaker]), $this->world->speakerRows->remove($speaker)]);
            self::assertSame([null, [], null], [$this->world->eventRows->get($event), $this->world->eventRows->many([$event]), $this->world->eventRows->remove($event)]);
            self::assertSame([null, null, [], [], null, false], [$this->world->participationRows->of($event, $ana), $this->world->participationRows->of('spring', $speaker), $this->world->participationRows->ofEvent($event), $this->world->participationRows->ofSpeaker($speaker), $this->world->participationRows->ofInvitation($speaker), $this->world->participationRows->remove($speaker)]);
            self::assertSame([null, [], [], [], null, false], [$this->world->talkRows->get($of), $this->world->talkRows->many([$of]), $this->world->talkRows->ofEvent($event), $this->world->talkRows->ofSpeaker($speaker), $this->world->talkRows->slides($of), $this->world->talkRows->removeSlides($of)]);
            self::assertSame([null, [], 0], [$this->world->messageRows->get($of), $this->world->messageRows->ofSpeaker($speaker), $this->world->messageRows->forgetSpeaker($speaker)]);
            $this->world->talkRows->withdraw($speaker);
        }

        self::assertSame([$talk => [$ana]], $this->world->talkRows->speakers([$talk]));
        self::assertSame([[], [], [], [], [], []], [$this->world->talkRows->speakers([]), $this->world->talkRows->slidesOf([]), $this->world->messageRows->counts([]), $this->world->feedbackRows->ofTalks([]), $this->world->feedbackRows->ofAuthors([]), $this->world->talkRows->many([])]);
    }

    public function testAKeyInCapitals(): void
    {
        $ana = $this->world->speaker('Ana', 'spring')->id;
        $talk = $this->world->talk($ana)->id;
        $slides = $this->world->slides->addAddress($talk, 'Deck', 'https://example.org/deck')->id;
        $message = $this->world->messages->send($talk, $ana, 'Hello', 'Come early.')->id;

        self::assertSame($ana, $this->world->speakerRows->get(strtoupper($ana))?->id);
        self::assertSame($ana, $this->world->participationRows->of('spring', strtoupper($ana))?->speaker);
        self::assertCount(1, $this->world->participationRows->ofSpeaker(strtoupper($ana)));
        self::assertSame($talk, $this->world->talkRows->get(strtoupper($talk))?->id);
        self::assertSame([$talk], array_map(static fn (Talk $one): string => $one->id, $this->world->talkRows->ofSpeaker(strtoupper($ana))));
        self::assertSame($slides, $this->world->talkRows->slides(strtoupper($slides))?->id);
        self::assertSame([$message], array_column($this->world->messageRows->ofSpeaker(strtoupper($ana)), 'id'));

        $this->world->talkRows->assign(strtoupper($talk), []);
        self::assertSame([], $this->world->talkRows->speakers([$talk]));
        $this->world->talkRows->assign($talk, [$ana]);
        $this->world->talkRows->withdraw(strtoupper($ana), 'autumn');
        self::assertSame([$talk => [$ana]], $this->world->talkRows->speakers([$talk]));
        $this->world->talkRows->withdraw(strtoupper($ana), 'spring');
        self::assertSame([], $this->world->talkRows->speakers([$talk]));
        self::assertTrue($this->world->talkRows->removeSlides(strtoupper($slides)));
        self::assertFalse($this->world->talkRows->removeSlides($slides));
        self::assertSame(1, $this->world->messageRows->forgetSpeaker(strtoupper($ana)));
        self::assertNull($this->world->messageRows->get($message));
        self::assertSame([], $this->world->talkRows->remove(strtoupper($talk)));
        self::assertNull($this->world->talkRows->remove($talk));
        self::assertSame('Ana Lopes', $this->world->speakerRows->change(strtoupper($ana), fn (Speaker $speaker) => $speaker->revise(new SpeakerProfile('Ana Lopes'), $this->world->clock->now()))->name());
        self::assertTrue($this->world->speakerRows->remove(strtoupper($ana)));
    }

    public function testTheOrders(): void
    {
        $ana = $this->world->speaker('Ana', 'spring')->id;
        $schedule = ['B late' => '12:00', 'C early' => '10:00', 'A early' => '10:00', 'Z' => null, 'Y' => null];
        $titles = static fn (array $talks): array => array_map(static fn (Talk $talk): string => $talk->title(), $talks);

        foreach ($schedule as $title => $hour) {
            $talk = $this->world->talks->create('spring', $title, null, [$ana]);

            if (null !== $hour) {
                $this->world->talks->schedule($talk->id, World::span('2027-04-10 '.$hour, '2027-04-10 13:00'));
            }
        }

        self::assertSame(['A early', 'C early', 'B late', 'Y', 'Z'], $titles($this->world->talkRows->ofEvent('spring')));
        self::assertSame(['B late', 'C early', 'A early', 'Z', 'Y'], $titles($this->world->talkRows->ofSpeaker($ana)));

        $names = static fn (array $speakers): array => array_map(static fn (Speaker $speaker): string => $speaker->name(), $speakers);

        foreach (['Zoé 100%', 'Zoé_', 'Bo!'] as $name) {
            $this->world->speakers->create(new SpeakerProfile($name));
        }

        self::assertSame(['Ana', 'Bo!', 'Zoé 100%', 'Zoé_'], $names($this->world->speakerRows->search('', 9)));
        self::assertSame(['Ana', 'Bo!'], $names($this->world->speakerRows->search('', 2)));
        self::assertSame([['Zoé 100%'], ['Zoé_'], ['Bo!'], ['Zoé 100%', 'Zoé_'], [], []], array_map(fn (string $name): array => $names($this->world->speakerRows->search($name, 9)), ['%', '_', '!', 'ZO', "A\0", "\xff"]));
    }

    /**
     * A name is found whatever its case, and as it is written on SQLite, whose LOWER() knows the letters of ASCII only.
     */
    public function testANameWithAccentsIsFound(): void
    {
        $this->world->speakers->create(new SpeakerProfile('Émile Zola'));
        self::assertCount(1, $this->world->speakerRows->search('Émile z', 9));
        self::assertCount($this->world->connection->getDatabasePlatform() instanceof SQLitePlatform ? 0 : 1, $this->world->speakerRows->search('émile', 9));
    }

    /**
     * What belongs to one talk, event or person is not read, nor removed, with that of another.
     */
    public function testNothingIsMixed(): void
    {
        $this->world->event('autumn');
        $ana = $this->world->speaker('Ana', 'spring', 'autumn')->id;
        $ben = $this->world->speaker('Ben', 'spring')->id;
        [$first, $second, $third] = [$this->world->talk($ana)->id, $this->world->talk($ben)->id, $this->world->talk($ana, $ben)->id];
        $now = $this->world->clock->now();
        $this->world->clock->modify('2027-04-10 15:00');

        // The later one first, so that the order is that of the time.
        $later = Slides::at('01a2b4cf-0000-7000-8000-000000000001', $first, 'Later', 'https://example.org/2', SlidesAudience::Speakers, $this->world->clock->now());
        $sooner = Slides::at('01a2b4cf-0000-7000-8000-000000000002', $first, 'Sooner', 'https://example.org/1', SlidesAudience::Speakers, $now);
        $other = Slides::at('01a2b4cf-0000-7000-8000-000000000003', $second, 'Other', 'https://example.org/3', SlidesAudience::Speakers, $now);
        $last = Slides::at('01a2b4cf-0000-7000-8000-000000000004', $third, 'Third', 'https://example.org/4', SlidesAudience::Speakers, $now);

        foreach ([$later, $sooner, $other, $last] as $slides) {
            self::assertTrue($this->world->talkRows->addSlides($slides, 2));
        }

        self::assertSame([$first => ['Sooner', 'Later'], $second => ['Other']], array_map(static fn (array $all): array => array_column($all, 'label'), $this->sortedAs([$first, $second], $this->world->talkRows->slidesOf([$first, $second]))));
        self::assertSame([$first => [$ana], $second => [$ben]], $this->sortedAs([$first, $second], $this->world->talkRows->speakers([$first, $second])));

        // The same author, as no key of the bundle gives, but the table allows.
        $author = str_repeat('a', 64);

        foreach ([[$first, 'b'], [$first, 'a'], [$second, 'a'], [$third, 'a']] as $given => [$talk, $by]) {
            $this->world->feedbackRows->give(new Feedback('01a2b4cf-0000-7000-8000-00000000001'.$given, $talk, str_repeat($by, 64), $given + 1, null, null, $now));
        }

        $ratings = static fn (array $all): array => array_map(static fn (Feedback $one): int => $one->rating(), $all);
        self::assertSame([$first => [2, 1], $second => [3]], array_map($ratings, $this->sortedAs([$first, $second], $this->world->feedbackRows->ofTalks([$first, $second]))));
        self::assertCount(3, $this->world->feedbackRows->ofAuthors([$author]));

        $this->world->talkRows->saveRoomNote(new RoomNote('spring', 'Room B', 'Spring'));
        $this->world->talkRows->saveRoomNote(new RoomNote('autumn', 'Room C', 'Autumn'));
        self::assertSame(['Room B'], array_keys($this->world->talkRows->roomNotes('spring')));

        self::assertCount(2, $this->world->talkRows->remove($first) ?? []);
        self::assertSame([$second], array_keys($this->world->talkRows->slidesOf([$first, $second])));
    }

    public function testTheMessagesAndTheirDeliveries(): void
    {
        $ana = $this->world->speaker('Ana', 'spring')->id;
        $talk = $this->world->talk($ana)->id;
        $rows = $this->world->messageRows;
        $now = $this->world->clock->now();
        $later = new AttendeeMessage('01a2b4cf-0000-7000-8000-000000000001', $talk, $ana, 'Later', 'Text', $now->modify('+1 hour'));
        $sooner = new AttendeeMessage('01a2b4cf-0000-7000-8000-000000000002', $talk, $ana, 'Sooner', 'Text', $now);

        self::assertSame([false, true, false, true], [$rows->add($later, 0), $rows->add($later, 1), $rows->add($sooner, 1), $rows->add($sooner, 2)]);
        self::assertSame(['Sooner', 'Later'], array_column($rows->ofSpeaker($ana), 'subject'));

        foreach ([$sooner, $later] as $message) {
            self::assertSame([true, true, false], [$rows->claim($message->id, 'zoe', $now), $rows->claim($message->id, 'ben', $now), $rows->claim($message->id, 'zoe', $now)]);
        }

        $rows->release($sooner->id, 'zoe');
        self::assertSame([false, true], [$rows->claim($later->id, 'zoe', $now), $rows->claim($sooner->id, 'zoe', $now)]);
        self::assertSame(2, $rows->forgetAttendee('zoe'));
        self::assertSame([false, true], [$rows->claim($sooner->id, 'ben', $now), $rows->claim($sooner->id, 'zoe', $now)]);

        // What the statements removed is no longer held in memory.
        self::assertTrue($rows->remove($later->id));
        self::assertFalse($this->world->entityManager->contains($later));
        $kept = $this->world->entityManager->getRepository(TalkSpeaker::class)->findOneBy(['talk' => $talk]);
        self::assertInstanceOf(TalkSpeaker::class, $kept);
        $this->world->talkRows->withdraw($ana);
        self::assertFalse($this->world->entityManager->contains($kept));
    }

    /**
     * An event gives back the invitations its speakers had, those never sent a link left out.
     */
    public function testWhatRemainsOfAnEvent(): void
    {
        $this->world->speaker('Ana', 'spring');
        $ben = $this->world->speaker('Ben', 'spring')->id;
        $this->world->token($ben);
        $invitation = $this->world->participationRows->of('spring', $ben)?->invitation();
        self::assertNotNull($invitation);
        self::assertSame([$invitation], $this->world->eventRows->remove('spring')?->invitations);
    }

    /**
     * What another request changed is read, not what this one has in memory.
     */
    public function testTheRowsAreReadAgain(): void
    {
        $ana = $this->world->speaker('Ana', 'spring');
        $talk = $this->world->talk($ana->id);
        $this->world->connection->executeStatement("UPDATE phil_speakers_speaker SET name = 'Ana Lopes'");
        $this->world->connection->executeStatement("UPDATE phil_speakers_talk SET title = 'Atlas'");
        $this->world->connection->executeStatement("UPDATE phil_speakers_event SET name = 'Later'");
        $this->world->connection->executeStatement("UPDATE phil_speakers_participation SET biography = 'Here'");

        foreach ([
            fn (): ?Speaker => $this->world->speakerRows->get($ana->id),
            fn (): ?Speaker => $this->world->speakerRows->byEmail('ana@example.org'),
            fn (): ?Speaker => $this->world->speakerRows->search('lopes', 1)[0] ?? null,
        ] as $read) {
            self::assertSame('Ana Lopes', $read()?->name());
            $this->world->connection->executeStatement("UPDATE phil_speakers_speaker SET headline = 'x'");
        }

        self::assertSame('x', $this->world->speakerRows->many([$ana->id])[$ana->id]->profile()->headline);
        self::assertSame(['Atlas', 'Later', 'Here'], [$this->world->talkRows->get($talk->id)?->title(), $this->world->eventRows->get('spring')?->name(), $this->world->participationRows->of('spring', $ana->id)?->biography()]);
        $this->world->connection->executeStatement("UPDATE phil_speakers_talk SET title = 'Globe'");
        self::assertSame('Globe', $this->world->talkRows->ofEvent('spring')[0]->title());
        $this->world->connection->executeStatement("UPDATE phil_speakers_talk SET title = 'Plan'");
        self::assertSame('Plan', $this->world->talkRows->ofSpeaker($ana->id)[0]->title());
    }

    /**
     * Two requests that pass the check at once: the constraint decides, and says it as the check does.
     */
    #[TestWith([Refusal::EmailTaken, 'add'])]
    #[TestWith([Refusal::EmailTaken, 'change'])]
    #[TestWith([Refusal::AccountTaken, 'add'])]
    #[TestWith([Refusal::AccountTaken, 'change'])]
    public function testWhatAnotherRequestTookMeanwhile(Refusal $refusal, string $way): void
    {
        $this->world->speakers->create(new SpeakerProfile('Other'));
        $ben = $this->world->speakers->create(new SpeakerProfile('Ben'))->id;
        $change = Refusal::EmailTaken === $refusal ? "email = 'ana@example.org'" : "account = 'user:ana'";
        $email = Refusal::EmailTaken === $refusal ? 'ana@example.org' : 'ben@example.org';
        $account = ResourceReference::of('user', 'ana');
        $this->world->entityManager->getEventManager()->addEventListener(Events::onFlush, new readonly class($this->world, $change) {
            public function __construct(private World $world, private string $change)
            {
            }

            public function onFlush(): void
            {
                $this->world->connection->executeStatement('UPDATE phil_speakers_speaker SET '.$this->change." WHERE name = 'Other'");
            }
        });

        self::assertRefused($refusal, 'add' === $way
            ? fn (): Speaker => $this->world->speakers->create(new SpeakerProfile('Ana'), $email, $account)
            : fn (): Speaker => $this->world->speakers->contact($ben, $email, $account));
    }

    /**
     * @template T
     *
     * @param list<string>     $keys
     * @param array<string, T> $rows
     *
     * @return array<string, T> the rows of the keys, in their order; any other row fails
     */
    private function sortedAs(array $keys, array $rows): array
    {
        $sorted = [];

        foreach ($keys as $key) {
            if (isset($rows[$key])) {
                $sorted[$key] = $rows[$key];
            }
        }

        self::assertCount(\count($rows), $sorted);

        return $sorted;
    }

    public function testTheTalksThatHaveFeedbackPageByPage(): void
    {
        $this->world->clock->modify('2027-04-10 15:00');
        $talks = [];

        for ($made = 0; $made < 3; ++$made) {
            $talks[] = $talk = $this->world->talk()->id;

            foreach (['zoe', 'ben'] as $person) {
                $this->world->registrations->people = [new Attendee($person, $person)];
                $this->world->feedback->give($talk, $person, 3);
            }
        }

        sort($talks);
        self::assertSame([[$talks[0], $talks[1]], [$talks[2]], []], [$this->world->feedbackRows->talks('', 2), $this->world->feedbackRows->talks($talks[1], 2), $this->world->feedbackRows->talks($talks[2], 2)]);
    }
}
