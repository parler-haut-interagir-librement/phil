<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Tests\Integration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\ORM\Tools\SchemaValidator;
use Override;
use Phil\ClassifiedsBundle\Application\SweepResult;
use Phil\ClassifiedsBundle\Domain\AdQuery;
use Phil\ClassifiedsBundle\Domain\Model\Ad;
use Phil\ClassifiedsBundle\Domain\Model\AdResponse;
use Phil\ClassifiedsBundle\Domain\Outcome;
use Phil\ClassifiedsBundle\Tests\Unit\Fixture\AssertsRefusal;
use Phil\ClassifiedsBundle\Tests\Unit\Fixture\World;
use Phil\Listings\ListingStatus;
use Phil\Listings\Location;
use Phil\Listings\Moderation;
use Phil\Listings\ResponseId;
use Phil\Listings\ResponseStatus;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * The ads on a real server read from the environment: what comes back is what was kept, identifiers that differ by case
 * stay apart, and what several processes do at the same instant breaks no rule.
 */
abstract class ServerTestCase extends TestCase
{
    use AssertsRefusal;

    private ?Connection $connection = null;

    /**
     * The variable of the server's URL.
     */
    abstract protected function variable(): string;

    #[Override]
    protected function tearDown(): void
    {
        if ($this->connection instanceof Connection) {
            foreach ([AdResponse::TABLE, Ad::TABLE] as $table) {
                $this->connection->executeStatement('DROP TABLE IF EXISTS '.$table);
            }

            $this->connection->close();
        }

        $this->connection = null;
    }

    public function testTheTablesAreThoseOfTheMapping(): void
    {
        $world = $this->world();
        $statements = array_filter(new SchemaValidator($world->entityManager)->getUpdateSchemaList(), static fn (string $sql): bool => str_contains($sql, 'phil_classifieds'));

        self::assertSame([], $statements);
    }

    public function testAnAdComesBackWhole(): void
    {
        $world = $this->world();
        $content = World::content(
            title: 'Jeu 🎲 « Forêt »',
            description: "Première ligne\nDeuxième ligne 🎲",
            location: Location::area('Montréal', '12, rue de l’Église'),
            fields: ['condition' => ['used'], 'languages' => ['fr', '38'], 'players' => 4, 'complete' => true],
            event: 'spring',
            hours: [World::hours('2027-04-10 10:00', '2027-04-10 11:00')],
            minimumAge: 13,
            places: ['library'],
        );
        $ad = $world->ad(content: $content);
        [$listing, $details, $created] = [$ad->listing(), $ad->details(), $ad->createdAt];
        $read = $world->stored();

        self::assertNotSame($ad, $read);
        self::assertEquals([$listing, $details, $created], [$read->listing(), $read->details(), $read->createdAt]);
    }

    public function testIdentifiersThatDifferByCaseAreKeptApart(): void
    {
        $world = $this->world();
        $world->ad('ad-1');
        $world->ad('AD-1', 'Ada');
        $world->respond('bob');
        $world->respond('Bob');

        self::assertSame(['Ada', 'ada'], [$world->stored('AD-1')->listing()->author->value, $world->stored('ad-1')->listing()->author->value]);
        self::assertSame(['AD-1'], World::ids($world->board->ofAuthor(World::member('Ada'))));
        self::assertCount(2, $world->responses->ofAd(World::id('ad-1'), World::member('ada')));
        self::assertSame([], $world->responses->ofAd(World::id('AD-1'), World::member('Ada')));
        self::assertNull($world->repository->get(World::id('Ad-1')));
        $world->repository->remove($world->stored('AD-1'));
        self::assertSame([1, 2], $world->rows());
        $world->repository->remove($world->stored('ad-1'));
        self::assertSame([0, 0], $world->rows());
    }

    public function testASearch(): void
    {
        $world = $this->world();
        $world->ad('here', content: World::content(location: Location::area('Montréal')));
        $world->ad('mailed', content: World::content(location: Location::online()));
        $world->ad('fair', content: World::content(category: 'toys', event: 'spring', hours: [World::hours('2027-04-10 10:00', '2027-04-10 11:00')]));

        $found = static fn (AdQuery $query): array => World::ids($world->board->search($query)->ads);

        self::assertSame(['here'], $found(AdQuery::of(area: 'MONTRÉAL', byMail: false)));
        self::assertSame(['fair'], $found(AdQuery::of(event: 'spring')));
        self::assertSame(['fair', 'here', 'mailed'], $found(AdQuery::of(from: World::dollars('25.00'), upTo: World::dollars('25.00'))));
        self::assertSame([], $found(AdQuery::of(upTo: World::dollars('24.99'))));
    }

    public function testTheReportsOfOneMemberAreForgotten(): void
    {
        $world = $this->world();
        $world->ad();

        foreach (['a_b', 'axb', 'A_b'] as $reporter) {
            $world->ads->report(World::id('ad-1'), World::member($reporter));
        }

        self::assertSame(['ad-1'], World::ids($world->repository->reportedBy(World::member('a_b'))));
        self::assertSame(1, $world->repository->forgetReporter(World::member('a_b')));
        self::assertSame([false, true, true], array_map($world->stored()->isReportedBy(...), ['a_b', 'axb', 'A_b']));
        self::assertSame(0, $world->repository->forgetReporter(World::member('a_b')));
    }

    public function testTheSweepAndThePurge(): void
    {
        $world = $this->world();
        $world->ad();
        $world->travel('+27 days');
        self::assertEquals(new SweepResult(0, 1), $world->upkeep->sweep(10));
        $world->travel('+3 days');
        self::assertEquals(new SweepResult(1, 0), $world->upkeep->sweep(10));
        $world->travel('+365 days +1 second');
        self::assertSame(1, $world->upkeep->purge(10));
        self::assertSame([0, 0], $world->rows());
    }

    /**
     * An ad read, changed by another process, then changed here: the row is read again under its lock.
     */
    public function testAnAdAlreadyReadIsReadAgainUnderItsLock(): void
    {
        $world = $this->world();
        $world->ad();

        $other = new World($this->connect(), create: false);
        $other->travel('+1 day -1 minute');
        $other->ads->edit(World::id('ad-1'), World::member('ada'), World::content(title: 'Changed elsewhere'));
        $other->entityManager->getConnection()->close();

        self::assertSame('Changed elsewhere', $world->repository->change(World::id('ad-1'), static fn (Ad $ad): string => $ad->title()));
    }

    public function testAChangeThatFailsLeavesNothing(): void
    {
        $world = $this->world();
        $world->ad();

        self::assertThrows(RuntimeException::class, static fn (): mixed => $world->repository->change(World::id('ad-1'), static function (Ad $ad) use ($world): void {
            $ad->close($ad->listing(), Outcome::Sold, 7, $world->clock->now());
            $world->entityManager->flush();

            throw new RuntimeException('It fails.');
        }));
        self::assertTrue($world->entityManager->isOpen());
        self::assertNull($world->stored()->outcome());
    }

    public function testTheLastPlaceIsTakenOnce(): void
    {
        $world = $this->world();
        $world->ad();
        $world->respond('first');
        $world->respond('second');

        self::assertSame(['done', 'full', 'full', 'full', 'full'], $this->race(array_map(static fn (int $number): array => ['respond', 'ad-1', 'member-'.$number], range(1, 5))));
        self::assertSame([1, 3], $world->rows());
    }

    public function testAMemberSendingTheFormTwiceRespondsOnce(): void
    {
        $world = $this->world();
        $world->ad();

        self::assertCount(1, array_keys($this->race(array_fill(0, 4, ['respond', 'ad-1', 'bob'])), 'done', true));
        self::assertSame([1, 1], $world->rows());
    }

    public function testAResponseIsAcceptedOnce(): void
    {
        $world = $this->world();
        $world->ad();

        $response = $world->respond()->id;

        self::assertCount(1, array_keys($this->race(array_fill(0, 4, ['accept', $response, 'ada'])), 'done', true));
    }

    /**
     * Whichever comes first, no response waits on an ad that closed.
     */
    public function testAnAdClosedWhileMembersRespond(): void
    {
        $world = $this->world();

        foreach (range(1, 4) as $round) {
            $ad = 'ad-'.$round;
            $world->ad($ad);
            $this->race([['respond', $ad, 'bob'], ['close', $ad, 'ada'], ['respond', $ad, 'eve']]);

            self::assertSame(ListingStatus::Closed, $world->stored($ad)->status());

            foreach (['bob', 'eve'] as $member) {
                self::assertNotSame(ResponseStatus::Pending, $world->answers->get(ResponseId::of($member.'-'.$ad))?->status());
            }
        }
    }

    /**
     * Whichever comes first, a text the moderator did not read is not published.
     */
    public function testAnAdEditedWhileItIsApproved(): void
    {
        $world = $this->world(Moderation::BeforePublication);

        foreach (range(1, 4) as $round) {
            $ad = 'ad-'.$round;
            $world->ad($ad);
            $outcomes = $this->race([['approve', $ad, 'team'], ['edit', $ad, 'ada']]);

            self::assertContains($outcomes, [['done', 'done'], ['ConcurrentChange', 'done']]);
            self::assertSame(['Changed', ListingStatus::PendingReview], [$world->stored($ad)->title(), $world->stored($ad)->status()]);
        }
    }

    public function testAnAdClosedKeepsItsOutcome(): void
    {
        $world = $this->world();
        $world->ad();

        $outcomes = $this->race(array_fill(0, 3, ['close', 'ad-1', 'ada']));

        self::assertCount(1, array_keys($outcomes, 'done', true));
        self::assertSame(Outcome::Sold, $world->stored()->outcome());
    }

    private function world(Moderation $moderation = Moderation::AfterPublication): World
    {
        return new World($this->connection ??= $this->connect(), moderation: $moderation);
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
     * @param list<array{string, string, string}> $racers what each does, on what, and who it is
     *
     * @return list<string> what each got, sorted
     */
    private function race(array $racers): array
    {
        $php = new PhpExecutableFinder()->find(false);
        self::assertIsString($php);
        $barrier = sys_get_temp_dir().'/phil-classifieds-race-'.bin2hex(random_bytes(8));
        $processes = [];

        foreach ($racers as $racer) {
            $process = new Process([$php, __DIR__.'/race.php', (string) getenv($this->variable()), ...$racer, $barrier]);
            $process->start();
            $processes[] = $process;
        }

        // Every racer has had the time to connect; the file sets them off together.
        usleep(800_000);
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
