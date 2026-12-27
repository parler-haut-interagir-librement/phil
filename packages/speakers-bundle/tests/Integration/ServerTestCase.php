<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Tests\Integration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\Resource\ResourceReference;
use Phil\SpeakersBundle\Application\Attendee;
use Phil\SpeakersBundle\Domain\Enum\Refusal;
use Phil\SpeakersBundle\Domain\Model\Speaker;
use Phil\SpeakersBundle\Domain\Model\SpeakerEvent;
use Phil\SpeakersBundle\Domain\ValueObject\SpeakerProfile;
use Phil\SpeakersBundle\Tests\Unit\Fixture\Refused;
use Phil\SpeakersBundle\Tests\Unit\Fixture\RepositoryContract;
use Phil\SpeakersBundle\Tests\Unit\Fixture\World;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * The tables on a real server read from the environment: the contract SQLite keeps, what only a server says of its keys
 * and texts, and several processes at the same instant.
 */
abstract class ServerTestCase extends RepositoryContract
{
    use Refused;

    /**
     * The variable of the server's URL.
     */
    abstract protected function variable(): string;

    #[Override]
    protected function world(): World
    {
        $world = new World(self::connect($this->url()));
        $world->createSchema();

        return $world;
    }

    #[Override]
    protected function tearDown(): void
    {
        if (isset($this->world)) {
            $this->world->removeFiles();
            // Another entity manager: the one of the test may be closed.
            new World($this->world->connection)->dropSchema();
            $this->world->connection->close();
        }
    }

    public static function connect(string $url): Connection
    {
        return DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url));
    }

    public function testTheSchemaHasNothingLeftToChange(): void
    {
        // The tests of other packages may keep their tables in the same database at the same time.
        $this->world->connection->getConfiguration()->setSchemaAssetsFilter(static fn (string $name): bool => 1 === preg_match('/^(public\.)?phil_(speakers|access_link)/', $name));
        self::assertSame([], new SchemaTool($this->world->entityManager)->getUpdateSchemaSql($this->world->entityManager->getMetadataFactory()->getAllMetadata()));
    }

    /**
     * Two keys that differ by their case or an accent alone are two keys.
     */
    public function testTheKeysCompareByteByByte(): void
    {
        $ann = $this->world->speakers->create(new SpeakerProfile('Ann'), 'ann@example.org', ResourceReference::of('user', 'Ann'))->id;
        $other = $this->world->speakers->create(new SpeakerProfile('ann'), 'ann2@example.org', ResourceReference::of('user', 'ann'))->id;
        self::assertSame([$ann, $other, null], array_map(fn (string $key): ?string => $this->world->speakerRows->byAccount(ResourceReference::of('user', $key))?->id, ['Ann', 'ann', 'ANN']));

        $this->world->event('Spring');
        self::assertSame(['spring', 'Spring'], [$this->world->eventRows->get('spring')?->id, $this->world->eventRows->get('Spring')?->id]);
        self::assertNull($this->world->eventRows->get('SPRING'));

        foreach (['Café', 'Cafe', 'cafe'] as $room) {
            $this->world->talks->noteRoom('spring', $room, 'Note of '.$room);
        }

        self::assertCount(3, $this->world->talkRows->roomNotes('spring'));
        $this->world->talks->noteRoom('spring', 'cafe', '');
        self::assertSame(['Cafe', 'Café'], array_keys($this->sorted($this->world->talkRows->roomNotes('spring'))));

        if ($this->world->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform) {
            $other = $this->world->connection->fetchFirstColumn("SELECT CONCAT(TABLE_NAME, '.', COLUMN_NAME) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE 'phil\\_speakers\\_%' AND COLUMN_KEY <> '' AND COLLATION_NAME <> 'utf8mb4_bin'");
            self::assertSame(['phil_speakers_speaker.name'], $other);
        }
    }

    /**
     * A key read no further than its NUL byte would find the speaker of another account.
     */
    public function testAKeyWithANulByteFindsNobody(): void
    {
        $this->world->speakers->create(new SpeakerProfile('Ana'), 'ana@example.org', ResourceReference::of('user', 'ana'));

        foreach (["ana\0", "ana\0ben"] as $key) {
            self::assertNull($this->world->speakerRows->byAccount(ResourceReference::of('user', $key)));
        }

        self::assertNull($this->world->speakerRows->byEmail("ana@example.org\0"));
        $this->world->talks->noteRoom('spring', 'Room B', 'Left door');
        self::assertCount(1, $this->world->talkRows->roomNotes('spring'));
    }

    public function testTheTextsComeBackAsTheyWere(): void
    {
        $biography = "Zoé — 東京 🗺\nl'été";
        $ana = $this->world->speakers->create(new SpeakerProfile('Élodie', biography: $biography))->id;
        $this->world->entityManager->clear();
        self::assertSame($biography, $this->world->speakerRows->get($ana)?->profile()->biography);
        self::assertSame(['Élodie'], array_map(static fn (Speaker $one): string => $one->name(), $this->world->speakerRows->search('ÉLO', 5)));
    }

    /**
     * A message handed again inside a transaction leaves that transaction usable.
     */
    public function testADeliveryClaimedTwiceInsideATransaction(): void
    {
        [, $talk, $message] = $this->talkWithAMessage();
        $connection = $this->world->connection;
        $connection->beginTransaction();
        self::assertSame([true, false], [$this->world->messageRows->claim($message, 'zoe', $this->world->clock->now()), $this->world->messageRows->claim($message, 'zoe', $this->world->clock->now())]);
        self::assertSame($talk, $connection->fetchOne('SELECT talk_id FROM phil_speakers_message'));
        $connection->commit();
        self::assertFalse($this->world->messageRows->claim($message, 'zoe', $this->world->clock->now()));
    }

    public function testOneOfSeveralSpeakersHasTheAddress(): void
    {
        self::assertSame(['done', 'email_taken', 'email_taken', 'email_taken'], $this->race('create'));
        self::assertCount(1, $this->world->speakerRows->search('', 9));
    }

    /**
     * Two connections, each having read the event before the other saves it: the second is refused, keeps its entity
     * manager with what it has yet to flush, and saves when it starts again.
     */
    public function testAnEventSavedAtTheSameInstantIsRefusedAndNothingIsLost(): void
    {
        $other = new World(self::connect($this->url()), files: $this->world->directory);
        $other->clock->modify('2027-03-02');

        $pending = new Speaker('0195d5a0-0000-7000-8000-000000000001', new SpeakerProfile('Ana'), $other->clock->now());
        $other->entityManager->persist($pending);

        self::assertNull($other->eventRows->get('summer'));
        $this->world->event('summer');
        $late = new SpeakerEvent('summer', 'Late', 'UTC', World::moment('2027-07-10 09:00'), World::moment('2027-07-11 18:00'));
        self::assertRefused(Refusal::EventBusy, static fn (): SpeakerEvent => $other->eventRows->add($late));
        self::assertSame('Spring Days', $this->world->events->get('summer')->name());

        $read = $other->events->get('summer');
        $this->world->events->save('summer', 'Summer', 'UTC', World::moment('2027-07-10 09:00'), World::moment('2027-07-11 18:00'));
        self::assertRefused(Refusal::EventBusy, static fn (): SpeakerEvent => $other->eventRows->change($read, static fn (SpeakerEvent $one) => $one->revise('Late', 'UTC', $one->span()->start, $one->span()->end)));
        self::assertSame('Summer', $this->world->events->get('summer')->name());

        self::assertTrue($other->entityManager->isOpen());
        $other->entityManager->flush();
        self::assertNotNull($this->world->speakerRows->get($pending->id));
        $other->events->save('summer', 'Late', 'UTC', World::moment('2027-07-10 09:00'), World::moment('2027-07-11 18:00'));
        self::assertSame('Late', $this->world->events->get('summer')->name());
        $other->connection->close();
    }

    /**
     * An event refused inside the caller's transaction leaves that transaction usable.
     */
    public function testAnEventRefusedInsideATransaction(): void
    {
        $connection = $this->world->connection;
        $connection->beginTransaction();

        $again = new SpeakerEvent('spring', 'Again', 'UTC', World::moment('2027-07-10 09:00'), World::moment('2027-07-11 18:00'));
        self::assertRefused(Refusal::EventBusy, fn (): SpeakerEvent => $this->world->eventRows->add($again));
        $this->world->event('summer');
        $connection->commit();
        self::assertSame(2, $this->rows('phil_speakers_event'));
    }

    /**
     * One that reads after another has saved changes the event; those at the same instant are refused, never an error
     * of the database.
     */
    public function testAnEventSavedBySeveralAtOnce(): void
    {
        $outcomes = $this->race('event');
        self::assertContains('done', $outcomes);
        self::assertSame([], array_diff($outcomes, ['done', 'event_busy']));
        self::assertSame(1, $this->rows("phil_speakers_event WHERE id = 'summer'"));
    }

    public function testAnInvitationRepeatedIsOne(): void
    {
        $ana = $this->world->speaker()->id;
        self::assertSame(['done', 'done', 'done', 'done'], $this->race('invite', $ana));
        self::assertCount(1, $this->world->participationRows->ofEvent('spring'));
        self::assertSame(['done', 'done', 'done', 'done'], $this->race('link', $ana));
        // Each link opens, all of the one invitation that is not revoked.
        self::assertSame([1, 4], [$this->rows('phil_access_link_invitation WHERE revoked_at IS NULL'), $this->rows('phil_access_link WHERE invitation_id = (SELECT id FROM phil_access_link_invitation WHERE revoked_at IS NULL)')]);
    }

    public function testOneOfSeveralChangesOfATalkIsKept(): void
    {
        $ana = $this->world->speaker('Ana', 'spring')->id;
        $talk = $this->world->talk($ana)->id;
        $token = $this->world->token($ana);
        self::assertSame(['done', 'stale', 'stale', 'stale'], $this->race('rewrite', $token, $talk));
    }

    public function testNoMoreSlidesThanTheBound(): void
    {
        $talk = $this->world->talk()->id;
        $this->world->slides->addAddress($talk, 'One', 'https://example.org/1');
        $this->world->slides->addAddress($talk, 'Two', 'https://example.org/2');
        self::assertSame(['done', 'too_many_slides', 'too_many_slides', 'too_many_slides'], $this->race('slides', $talk));
        self::assertCount(1, $this->world->files());
    }

    public function testNoMoreMessagesThanTheBound(): void
    {
        [$ana, $talk] = $this->talkWithAMessage();

        foreach (['2', '3', '4'] as $subject) {
            $this->world->messages->send($talk, $ana, $subject, 'Text');
        }

        self::assertSame(['done', 'too_many_messages', 'too_many_messages', 'too_many_messages'], $this->race('message', $ana, $talk));
        self::assertSame(5, $this->rows('phil_speakers_message'));
    }

    public function testTheFeedbackOfOnePersonIsOne(): void
    {
        $talk = $this->world->talk()->id;
        self::assertSame(['done', 'done', 'done', 'done'], $this->race('feedback', $talk));
        self::assertSame(1, $this->rows('phil_speakers_feedback'));
    }

    public function testADeliveryIsClaimedOnce(): void
    {
        [, , $message] = $this->talkWithAMessage();
        self::assertSame(['done', 'taken', 'taken', 'taken'], $this->race('claim', $message));
    }

    /**
     * Slides added while their talk goes, talks added while their event goes: nothing is left of what went.
     */
    public function testNothingIsAddedToWhatGoes(): void
    {
        $talk = $this->world->talk()->id;
        self::assertContains('done', $this->race('slides_or_remove', $talk));
        self::assertSame([0, 0, []], [$this->rows('phil_speakers_talk'), $this->rows('phil_speakers_slides'), $this->world->files()]);

        self::assertContains('done', $this->race('talk_or_remove'));
        self::assertSame([0, 0], [$this->rows('phil_speakers_event'), $this->rows('phil_speakers_talk')]);
    }

    /**
     * @return array{string, string, string} the speaker, the talk and the message
     */
    private function talkWithAMessage(): array
    {
        $ana = $this->world->speaker('Ana', 'spring')->id;
        $talk = $this->world->talk($ana)->id;
        $this->world->registrations->people = [new Attendee('zoe', 'Zoé', 'zoe@example.org')];

        return [$ana, $talk, $this->world->messages->send($talk, $ana, 'Hello', 'Come early.')->id];
    }

    private function rows(string $from): int
    {
        return $this->world->count($from);
    }

    /**
     * @param array<array-key, mixed> $notes
     *
     * @return array<array-key, mixed>
     */
    private function sorted(array $notes): array
    {
        ksort($notes);

        return $notes;
    }

    private function url(): string
    {
        $url = getenv($this->variable());

        if (!\is_string($url) || '' === $url) {
            self::markTestSkipped(\sprintf('Set %s to run this test against a real server (phil-dev services up).', $this->variable()));
        }

        return $url;
    }

    /**
     * Four processes set off together.
     *
     * @return list<string> what each got, sorted: "done", or the reason of a refusal
     */
    private function race(string $what, string ...$arguments): array
    {
        $php = new PhpExecutableFinder()->find(false);
        self::assertIsString($php);
        $barrier = sys_get_temp_dir().'/phil-speakers-race-'.bin2hex(random_bytes(8));
        $processes = [];

        foreach (range(1, 4) as $racer) {
            $process = new Process([$php, __DIR__.'/race.php', $this->url(), $this->world->directory, $barrier, (string) $racer, $what, ...array_values($arguments)]);
            $process->start();
            $processes[] = $process;
        }

        // Every racer has had the time to connect; the file sets them off together.
        usleep(1_000_000);
        touch($barrier);
        $outcomes = [];

        foreach ($processes as $process) {
            $process->wait();
            self::assertTrue($process->isSuccessful(), $process->getErrorOutput().$process->getOutput());
            $outcomes[] = trim($process->getOutput());
        }

        unlink($barrier);
        sort($outcomes);

        return $outcomes;
    }
}
