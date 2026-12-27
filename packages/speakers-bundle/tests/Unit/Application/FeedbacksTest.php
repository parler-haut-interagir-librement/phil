<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Tests\Unit\Application;

use InvalidArgumentException;
use Override;
use Phil\SpeakersBundle\Application\Attendee;
use Phil\SpeakersBundle\Application\Feedbacks;
use Phil\SpeakersBundle\Domain\Enum\Refusal;
use Phil\SpeakersBundle\Domain\Event\FeedbackGiven;
use Phil\SpeakersBundle\Domain\Model\Feedback;
use Phil\SpeakersBundle\Domain\Model\Talk;
use Phil\SpeakersBundle\Infrastructure\Doctrine\DoctrineFeedbackRepository;
use Phil\SpeakersBundle\Tests\Unit\Fixture\Refused;
use Phil\SpeakersBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Attendee::class)]
#[CoversClass(Feedbacks::class)]
#[CoversClass(FeedbackGiven::class)]
#[CoversClass(DoctrineFeedbackRepository::class)]
final class FeedbacksTest extends TestCase
{
    use Refused;

    private World $world;

    private Talk $talk;

    #[Override]
    protected function setUp(): void
    {
        $this->world = World::inMemory();
        $this->world->event();
        $this->world->registrations->people = [new Attendee('zoe', 'Zoé'), new Attendee('ben', 'Ben')];

        $this->talk = $this->world->talk();
        $this->world->listeners->forget();
        $this->world->clock->modify('2027-04-10 15:00:00');
    }

    public function testFeedbackIsTakenFromTheEndOfTheTalkForThirtyDays(): void
    {
        $feedback = $this->world->feedback;

        foreach (['2027-04-10 14:59:59' => false, '2027-04-10 15:00:00' => true, '2027-05-10 14:59:59' => true, '2027-05-10 15:00:00' => false] as $moment => $open) {
            $this->world->clock->modify($moment);
            self::assertSame($open, $feedback->isOpen($this->talk, $this->world->clock->now()), $moment);
        }

        self::assertRefused(Refusal::FeedbackClosed, fn () => $feedback->give($this->talk->id, 'zoe', 5));
        $this->world->clock->modify('2027-04-10 15:00:00');
        $draft = $this->world->talks->publish($this->talk->id, false);
        self::assertFalse($feedback->isOpen($draft, $this->world->clock->now()));
        $this->world->talks->schedule($draft->id, null);
        self::assertFalse($feedback->isOpen($this->world->talks->publish($draft->id, true), $this->world->clock->now()));
        self::assertNotFound('talk', static fn () => $feedback->give('unknown', 'zoe', 5));
    }

    public function testOnePersonGivesOneFeedbackWhichTheyMayChange(): void
    {
        $feedback = $this->world->feedback;
        self::assertNull($feedback->of($this->talk->id, 'zoe'));
        $feedback->give(strtoupper($this->talk->id), 'zoe', 2, 'Too fast');
        $feedback->give($this->talk->id, 'ben', 4);

        $this->world->clock->modify('+1 minute');
        $feedback->give($this->talk->id, 'zoe', 5, 'Clear', 'Zoé');

        $kept = $this->world->feedbackRows->ofTalks([$this->talk->id])[$this->talk->id];
        self::assertCount(2, $kept);
        $mine = $feedback->of(strtoupper($this->talk->id), 'zoe');
        self::assertSame([5, 'Clear', 'Zoé', '15:01'], [$mine?->rating(), $mine?->comment(), $mine?->signature(), $mine?->givenAt()->format('H:i')]);
        self::assertEquals(array_fill(0, 3, new FeedbackGiven($this->talk->id)), $this->world->listeners->heard());
        self::assertSame([], $this->world->feedbackRows->ofTalks([]));
        self::assertSame([], $this->world->feedbackRows->ofAuthors([]));
    }

    public function testNobodyButTheAttendees(): void
    {
        self::assertRefused(Refusal::NotAttendee, fn () => $this->world->feedback->give($this->talk->id, 'cleo', 5));
        self::assertRefused(Refusal::NotAttendee, fn () => $this->feedbacks(World::KEY)->give($this->talk->id, '', 5));
        self::assertRefused(Refusal::Rating, fn () => $this->world->feedback->give($this->talk->id, 'zoe', 6));
        self::assertSame([], $this->world->listeners->heard());

        // Without a directory, anyone known.
        $this->feedbacks(World::KEY)->give($this->talk->id, 'cleo', 5);
        self::assertSame(5, $this->feedbacks(World::KEY)->of($this->talk->id, 'cleo')?->rating());
    }

    /**
     * The table names nobody, and does not say that two talks heard the same person.
     */
    public function testTheAuthorIsAHashOfItsOwnInEachTalk(): void
    {
        $other = $this->world->talk();
        $this->world->feedback->give($this->talk->id, 'zoe', 5);
        $this->world->feedback->give($other->id, 'zoe', 5);

        $authors = array_map(static fn (Feedback $one): string => $one->author, $this->world->feedback->ofPerson('zoe'));

        self::assertCount(2, array_unique($authors));
        self::assertSame(hash_hmac('sha256', $this->talk->id."\nzoe", World::KEY), $this->world->feedback->of($this->talk->id, 'zoe')?->author);
        self::assertSame([], $this->feedbacks(strrev(World::KEY))->ofPerson('zoe'));
    }

    /**
     * Two people whose identifiers differ by their case only, or past a NUL byte, are two people.
     */
    public function testPeopleAreToldApartByteByByte(): void
    {
        $this->world->registrations->people = [new Attendee('zoe', 'Zoé'), new Attendee('Zoe', 'Zoé'), new Attendee("zoe\0", 'Zoé')];

        foreach (['zoe', 'Zoe', "zoe\0"] as $person) {
            $this->world->feedback->give($this->talk->id, $person, 5);
        }

        self::assertSame(1, $this->world->feedback->forgetPerson('Zoe'));
        self::assertCount(1, $this->world->feedback->ofPerson('zoe'));
        self::assertCount(1, $this->world->feedback->ofPerson("zoe\0"));
    }

    /**
     * What a person said is found and forgotten past the first page of 500 talks.
     */
    public function testAPersonIsFoundInMoreTalksThanAPageHolds(): void
    {
        $now = $this->world->clock->now();

        foreach (range(1, 1000) as $number) {
            $talk = \sprintf('0192d3a4-5b6c-7def-8123-%012d', $number);
            $person = \in_array($number, [1, 500, 501, 1000], true) ? 'zoe' : 'ben';
            $this->world->entityManager->persist(new Feedback($talk, $talk, hash_hmac('sha256', $talk."\n".$person, World::KEY), 5, (string) $number, null, $now->modify('+'.$number.' seconds')));
        }

        $this->world->entityManager->flush();
        self::assertSame(['1', '500', '501', '1000'], array_map(static fn (Feedback $one): ?string => $one->comment(), $this->world->feedback->ofPerson('zoe')));
        self::assertSame(4, $this->world->feedback->forgetPerson('zoe'));
        self::assertSame(0, $this->world->feedback->forgetPerson('zoe'));
        self::assertSame(996, $this->world->entityManager->getRepository(Feedback::class)->count());
    }

    public function testTheKey(): void
    {
        self::assertSame([], $this->feedbacks(str_repeat('k', 32))->ofPerson('zoe'));

        $this->expectExceptionObject(new InvalidArgumentException('The key of the feedback is at least 32 bytes: read it from the secrets vault.'));
        $this->feedbacks(str_repeat('k', 31));
    }

    private function feedbacks(string $key): Feedbacks
    {
        return new Feedbacks($this->world->feedbackRows, $this->world->talkRows, $this->world->clock, $key);
    }
}
