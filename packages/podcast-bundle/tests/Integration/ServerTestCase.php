<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Tests\Integration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\ORM\Tools\SchemaValidator;
use Override;
use Phil\PodcastBundle\Domain\Enum\Refusal;
use Phil\PodcastBundle\Domain\Model\Chapters;
use Phil\PodcastBundle\Domain\Model\CountedListener;
use Phil\PodcastBundle\Domain\Model\DailyDownloads;
use Phil\PodcastBundle\Domain\Model\Episode;
use Phil\PodcastBundle\Domain\Model\Podcast;
use Phil\PodcastBundle\Domain\Model\PrivateFeed;
use Phil\PodcastBundle\Domain\Model\Transcript;
use Phil\PodcastBundle\Domain\ValueObject\EpisodeDetails;
use Phil\PodcastBundle\Domain\ValueObject\Person;
use Phil\PodcastBundle\Tests\Unit\Fixture\AssertsRefusal;
use Phil\PodcastBundle\Tests\Unit\Fixture\World;
use Phil\TimedText\ChapterFormat;
use Phil\TimedText\TranscriptFormat;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * The podcasts on a real server read from the environment: what comes back is what was kept, identifiers that differ by
 * case stay apart, and what several processes do at the same instant loses nothing.
 */
abstract class ServerTestCase extends TestCase
{
    use AssertsRefusal;

    private ?Connection $connection = null;

    private ?World $world = null;

    /**
     * The variable of the server's URL.
     */
    abstract protected function variable(): string;

    #[Override]
    protected function tearDown(): void
    {
        if ($this->connection instanceof Connection) {
            foreach ([CountedListener::TABLE, DailyDownloads::TABLE, PrivateFeed::TABLE, Transcript::TABLE, Chapters::TABLE, Episode::TABLE, Podcast::TABLE] as $table) {
                $this->connection->executeStatement('DROP TABLE IF EXISTS '.$table);
            }

            $this->connection->close();
        }

        $this->world?->leave();
        $this->world = null;
        $this->connection = null;
    }

    public function testTheTablesAreThoseOfTheMapping(): void
    {
        $statements = array_filter(new SchemaValidator($this->world()->entityManager)->getUpdateSchemaList(), static fn (string $sql): bool => str_contains($sql, 'phil_podcast'));

        self::assertSame([], $statements);
    }

    public function testAnEpisodeComesBackWhole(): void
    {
        $world = $this->world();
        $details = new EpisodeDetails('Épisode 🎲', "Première ligne\n« Deuxième » 🎲", season: 1, number: 2, persons: [new Person('Zoé 🎲', 'guest')], richNotes: '<p>« Deuxième » 🎲</p>'.str_repeat('<p>é</p>', 12_000));
        $written = $world->published(details: $details, at: '2027-03-01 08:00:00 America/Toronto');
        $long = "WEBVTT\n\n".implode("\n\n", array_map(static fn (int $second): string => \sprintf("%02d:%02d.000 --> %02d:%02d.500\n%s", intdiv($second, 60), $second % 60, intdiv($second, 60), $second % 60, str_repeat('é🎲', 60)), range(0, 500)))."\n";
        $world->texts->saveTranscript($written->id, 'fr-CA', $long, TranscriptFormat::WebVtt, true);
        $world->texts->saveChapters($written->id, '{"version":"1.2.0","chapters":[{"startTime":0,"title":"Début 🎲"}]}', ChapterFormat::Json);

        $read = $world->afresh(static fn (): ?Episode => $world->episodeRows->bySlug($written->podcast, 'one'));

        self::assertNotNull($read);
        self::assertEquals([$details, $written->guid(), $written->publishedAt(), $written->audio()], [$read->details(), $read->guid(), $read->publishedAt(), $read->audio()]);
        self::assertGreaterThan(100_000, \strlen((string) $world->episodeRows->transcript($written->id, 'fr-ca')?->webVtt()));
        self::assertSame([$written->id => ['fr-ca' => true]], $world->episodeRows->captionsByLanguage([$written->id]));
        self::assertStringContainsString('🎲', (string) $world->episodeRows->chapters($written->id)?->json());
        self::assertTrue($world->episodes->remove($written->id));
        self::assertSame([0, 0, 0], [$world->rows(Episode::TABLE), $world->rows(Transcript::TABLE), $world->rows(Chapters::TABLE)]);
    }

    public function testSubscribersWhoDifferByCaseAreKeptApart(): void
    {
        $world = $this->world();
        $show = $world->podcast();
        $tokens = [$world->token('ada'), $world->token('Ada'), $world->token("ada\u{E9}")];

        self::assertSame(3, $world->rows(PrivateFeed::TABLE));
        self::assertTrue($world->feeds->revoke($show->id, 'Ada'));
        self::assertSame([true, false, true], array_map(static fn (string $token): bool => $world->feeds->opens($show, $token), $tokens));
    }

    public function testTheCountsAreRead(): void
    {
        $world = $this->world();
        $id = $world->published()->id;

        foreach (['2027-03-18' => ['a', 'b', 'a', 'c'], '2027-03-20' => ['a']] as $day => $digests) {
            foreach ($digests as $digest) {
                $world->log->count($id, $day, $digest);
            }
        }

        self::assertSame([[$id => 4], ['2027-03-18' => 3, '2027-03-20' => 1]], [$world->log->totals([$id, 'none']), $world->log->daily($id, '2027-03-18', '2027-03-20')]);
        $world->log->carryOver($id, '2027-03-18', 1_000_000_000);
        $world->log->carryOver($id, '2027-03-18', 1200);
        $world->log->carryOver($id, '2027-03-01', 5);
        self::assertSame(['2027-03-01' => 5, '2027-03-18' => 1203, '2027-03-20' => 1], $world->log->daily($id, '2027-03-01', '2027-03-20'));
        self::assertSame(3, $world->log->purge('2027-03-20'));
        self::assertSame([$id => 1209], $world->log->totals([$id]));
    }

    /**
     * The first of a day, all at once: the row of the day is not there yet.
     */
    public function testTwentyListenersAtOnceAreAllCounted(): void
    {
        $world = $this->world();
        $id = $world->published()->id;

        self::assertSame(array_fill(0, 20, 'true'), $this->race(array_map(static fn (int $number): array => ['count', $id, 'listener-'.$number], range(1, 20))));
        self::assertSame([$id => 20], $world->log->totals([$id]));
    }

    public function testOneListenerAskingTwentyTimesAtOnceIsCountedOnce(): void
    {
        $world = $this->world();
        $id = $world->published()->id;

        self::assertSame([...array_fill(0, 19, 'false'), 'true'], $this->race(array_fill(0, 20, ['count', $id, 'listener'])));
        self::assertSame([$id => 1], $world->log->totals([$id]));
    }

    public function testASlugIsTakenOnce(): void
    {
        $world = $this->world();
        self::assertSame(['done', ...array_fill(0, 4, Refusal::SlugTaken->value)], $this->race(array_fill(0, 5, ['create', 'show', 'ada'])));
        $show = $world->podcast();
        self::assertSame(['done', ...array_fill(0, 4, Refusal::SlugTaken->value)], $this->race(array_fill(0, 5, ['add', $show->id, 'one'])));
        self::assertSame([1, 1], [$world->rows(Podcast::TABLE), $world->rows(Episode::TABLE)]);
    }

    public function testASubscriberKeepsOneFeed(): void
    {
        $world = $this->world();
        $show = $world->podcast();

        foreach (['ada', 'bob', 'eve'] as $before => $subscriber) {
            self::assertSame(array_fill(0, 6, 'done'), $this->race(array_fill(0, 6, ['issue', $show->id, $subscriber])));
            self::assertSame($before + 1, $world->rows(PrivateFeed::TABLE));
        }
    }

    /**
     * An episode read here, changed by another process, then changed here: neither change is lost.
     */
    public function testAnEpisodeAlreadyReadIsReadAgainUnderItsLock(): void
    {
        $world = $this->world();
        $id = $world->draft()->id;
        $other = new World($this->connect(), create: false);
        $other->episodes->update($id, new EpisodeDetails('Changed elsewhere'));
        $other->entityManager->getConnection()->close();

        self::assertSame('Changed elsewhere', $world->episodes->publish($id)->details()->title);
    }

    /**
     * Whichever comes first, no text stays of an episode that is gone.
     */
    public function testATranscriptSavedWhileItsEpisodeIsRemoved(): void
    {
        $world = $this->world();

        foreach (range(1, 4) as $round) {
            $id = $world->published('e'.$round)->id;
            $outcomes = $this->race([['transcript', $id, 'en'], ['remove', $id, 'ada']]);

            self::assertContains($outcomes, [['done', 'done'], ['NotFound', 'done']]);
            self::assertSame([0, 0], [$world->rows(Episode::TABLE), $world->rows(Transcript::TABLE)]);
        }
    }

    protected function world(): World
    {
        return $this->world ??= new World($this->connection ??= $this->connect());
    }

    private function connect(): Connection
    {
        $url = getenv($this->variable());

        if (!\is_string($url) || '' === $url) {
            self::markTestSkipped(\sprintf('Set %s to run this test against a real server (phil-dev services up).', $this->variable()));
        }

        return DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url));
    }

    /**
     * One process for each, set off together.
     *
     * @param list<array{string, string, string}> $racers what each does, on what, and who it is or what it names
     *
     * @return list<string> what each got, sorted
     */
    protected function race(array $racers): array
    {
        $php = new PhpExecutableFinder()->find(false);
        self::assertIsString($php);
        $barrier = sys_get_temp_dir().'/phil-podcast-race-'.bin2hex(random_bytes(8));
        $processes = [];

        foreach ($racers as $racer) {
            $process = new Process([$php, __DIR__.'/race.php', (string) getenv($this->variable()), ...$racer, $barrier]);
            $process->start();
            $processes[] = $process;
        }

        // Every racer has had the time to connect; the file sets them off together.
        usleep(1_200_000);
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
