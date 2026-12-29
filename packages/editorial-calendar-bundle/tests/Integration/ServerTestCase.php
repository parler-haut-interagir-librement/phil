<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Tests\Integration;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\ORM\Tools\SchemaValidator;
use Override;
use Phil\EditorialCalendar\AuthorId;
use Phil\EditorialCalendar\ItemState;
use Phil\EditorialCalendar\PlannedItem;
use Phil\EditorialCalendarBundle\Domain\DueEntry;
use Phil\EditorialCalendarBundle\Domain\Enum\Refusal;
use Phil\EditorialCalendarBundle\Domain\Model\EditorialBatch;
use Phil\EditorialCalendarBundle\Domain\Model\EditorialItem;
use Phil\EditorialCalendarBundle\Domain\Model\FeedToken;
use Phil\EditorialCalendarBundle\Infrastructure\Privacy\EditorialCalendarPrivacy;
use Phil\EditorialCalendarBundle\Tests\Unit\Fixture\AssertsRefusal;
use Phil\EditorialCalendarBundle\Tests\Unit\Fixture\World;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * The calendar on a real server read from the environment: what comes back is what was kept, and what several processes
 * do at the same instant neither publishes twice nor loses an item.
 */
abstract class ServerTestCase extends TestCase
{
    use AssertsRefusal;

    /** What the publisher of the races writes, one row for each publication. */
    private const string ARTICLES = 'phil_editorial_test_article';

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
            foreach ([self::ARTICLES, FeedToken::TABLE, EditorialItem::TABLE, EditorialBatch::TABLE] as $table) {
                $this->connection->executeStatement('DROP TABLE IF EXISTS '.$table);
            }

            $this->connection->close();
        }

        [$this->world, $this->connection] = [null, null];
    }

    public function testTheTablesAreThoseOfTheMapping(): void
    {
        $statements = array_filter(new SchemaValidator($this->world()->entityManager)->getUpdateSchemaList(), static fn (string $sql): bool => str_contains($sql, 'phil_editorial') && !str_contains($sql, self::ARTICLES));

        self::assertSame([], $statements);
    }

    public function testAnItemComesBackWhole(): void
    {
        $world = $this->world();
        $item = $world->planner->plan(World::input('Épisode 🎲 « deux »', 'article:é🎲', '2199-12-31 23:59:59.75', 'fr-CA', 'ada', 'news'));
        $world->entityManager->clear();
        self::assertEquals($item, $world->read($item->id)->item());
        self::assertSame('2199-12-31 23:59:59.000 UTC', $world->read($item->id)->item()->publishAt?->format('Y-m-d H:i:s.v T'));
        self::assertCount(1, $world->calendar->between(World::at('2199-12-31 23:59:59'), World::at('2200-01-01'), 10)->calendar->items());
        self::assertCount(0, $world->calendar->between(World::at('2199-12-31'), World::at('2199-12-31 23:59:59'), 10)->calendar->items());
    }

    public function testAccountsThatDifferByCaseAreKeptApart(): void
    {
        $world = $this->world();
        $world->item('Of ada');
        $world->item('Of Ada', author: 'Ada');
        $world->feeds->issue('ada');
        $world->feeds->issue('Ada');

        $privacy = new EditorialCalendarPrivacy($world->calendar, $world->tokens);
        $titles = static fn (string $person): array => array_column((array) ($privacy->export(DataSubject::fromString($person))['items'] ?? []), 'title');

        self::assertSame([['Of ada'], ['Of Ada']], [$titles('ada'), $titles('Ada')]);
        self::assertSame([['Of ada'], ['Of Ada']], array_map(static fn (string $author): array => World::titles(...$world->calendar->ofAuthor(new AuthorId($author), 10)), ['ada', 'Ada']));
        $privacy->erase(DataSubject::fromString('ada'));
        self::assertSame([[], ['Of Ada'], ['Of ada']], [$titles('ada'), $titles('Ada'), $titles('erased')]);
        self::assertSame([null, true], [$world->feeds->issuedAt('ada'), $world->feeds->issuedAt('Ada') instanceof DateTimeImmutable]);
    }

    public function testAThousandLateGoOutInOrder(): void
    {
        $world = $this->world();
        $connection = $world->entityManager->getConnection();
        $model = $world->item('Model', ItemState::Scheduled, '2026-05-01');
        $row = $connection->fetchAssociative('SELECT * FROM '.EditorialItem::TABLE);
        self::assertIsArray($row);
        $connection->transactional(static function () use ($connection, $row): void {
            foreach (range(1, 1000) as $number) {
                $connection->insert(EditorialItem::TABLE, ['id' => \sprintf('0197a000-0000-7000-8000-%012d', $number), 'publish_at' => World::at('2026-05-02')->modify('+'.(1000 - $number).' seconds')->format('Y-m-d H:i:s')] + $row);
            }
        });
        $world->batch('Batch', '2026-05-02', $world->item('In batch', ItemState::Scheduled, '2026-05-02'));
        $due = $world->calendar->due(World::at('2026-05-06'), 3, 4);
        self::assertSame([[false, $model->id], [true, 'batch'], [false, '0197a000-0000-7000-8000-000000001000'], [false, '0197a000-0000-7000-8000-000000000999']], array_map(static fn (DueEntry $entry): array => [$entry->batch, $entry->batch ? 'batch' : $entry->id], $due));
        self::assertCount(1002, $world->calendar->due(World::at('2026-05-06'), 3, 5000));
    }

    /**
     * What the publisher wrote before it failed goes with the batch, by the connection or by the entity manager, even
     * when it flushed itself.
     */
    public function testAPublisherThatFailsLeavesNothing(): void
    {
        $world = $this->world();
        $batch = $world->batch('Batch', '2026-05-06 10:00', $world->item('One', ItemState::Scheduled, '2026-05-06'), $world->item('Two', ItemState::Scheduled, '2026-05-06'));
        $world->publisher->before = static function (PlannedItem $item) use ($world): void {
            $world->entityManager->getConnection()->insert(self::ARTICLES, ['item' => $item->id]);
            $world->entityManager->persist(new FeedToken($item->title, hash('sha256', $item->title), World::at('2026-05-06')));
            $world->entityManager->flush();

            if ('Two' === $item->title) {
                throw new RuntimeException('Failed.');
            }
        };

        self::assertSame([0, 1], [$world->publications->publishDue()->published, $world->readBatch($batch->id)->attempts()]);
        self::assertSame(['One' => 'scheduled', 'Two' => 'scheduled'], $world->states($batch->id));
        self::assertSame([0, 0], [$this->rows(self::ARTICLES), $this->rows(FeedToken::TABLE)]);

        $world->publisher->before = null;
        self::assertSame(1, $world->publications->publishDue()->published);
        self::assertSame(['One' => 'published', 'Two' => 'published'], $world->states($batch->id));
    }

    /**
     * Two crons, or one that lasts longer than a minute: each publication goes out once.
     */
    public function testCommandsAtTheSameTimePublishOnce(): void
    {
        $world = $this->world();

        foreach (range(1, 10) as $number) {
            $world->item('Item '.$number, ItemState::Scheduled, '2026-05-06 10:00');
        }

        foreach (range(1, 3) as $number) {
            $world->batch('Batch '.$number, '2026-05-06 10:00', $world->item('A'.$number, ItemState::Scheduled, '2026-05-06'), $world->item('B'.$number, ItemState::Scheduled, '2026-05-06'));
        }

        $outcomes = $this->race(array_fill(0, 5, ['due', '-', '-']));
        self::assertSame(13, array_sum(array_map(intval(...), $outcomes)), implode(' ', $outcomes));
        self::assertSame([16, 16], [$this->rows(self::ARTICLES), World::number($world->entityManager->getConnection()->fetchOne('SELECT COUNT(DISTINCT item) FROM '.self::ARTICLES))]);
        self::assertSame(0, World::number($world->entityManager->getConnection()->fetchOne('SELECT SUM(attempts) FROM '.EditorialItem::TABLE)));
    }

    public function testByHandDuringTheCommand(): void
    {
        $world = $this->world();

        foreach (range(1, 3) as $round) {
            $item = $world->item('Item '.$round, ItemState::Scheduled, '2026-05-06 10:00');
            $batch = $world->batch('Batch '.$round, '2026-05-06 10:00', $world->item('In '.$round, ItemState::Scheduled, '2026-05-06'));
            $this->race([['due', '-', '-'], ['publish', $item->id, '-'], ['publish-batch', $batch->id, '-'], ['due', '-', '-']]);
            self::assertSame(2 * $round, $this->rows(self::ARTICLES));
            self::assertSame(['In '.$round => 'published'], $world->states($batch->id));
            self::assertSame([ItemState::Published, 0], [$world->read($item->id)->state(), $world->read($item->id)->attempts()]);
        }
    }

    /**
     * Two people change one item from the same page: the second is told.
     */
    public function testTwoChangesOfOneItem(): void
    {
        $id = $this->world()->item('One', ItemState::Ready)->id;
        self::assertSame(['done', Refusal::Stale->value, Refusal::Stale->value], $this->race([['edit', $id, 'A'], ['edit', $id, 'B'], ['edit', $id, 'C']]));
    }

    public function testTheHundredthPlaceIsTakenOnce(): void
    {
        $world = $this->world();
        $batch = $world->batch('Batch', null, $world->item('First', ItemState::Ready))->id;

        foreach (range(2, 99) as $number) {
            $item = $world->item('Item '.$number);
            $world->planner->joinBatch($item->id, 1, $batch);
        }

        $racers = array_map(static fn (int $number): array => ['join', $world->item('Racer '.$number)->id, $batch], range(1, 5));
        self::assertSame([...array_fill(0, 4, Refusal::BatchFull->value), 'done'], $this->race($racers));
        self::assertCount(100, $world->calendar->itemsOf($batch));
    }

    /**
     * The last item leaves while another joins: a batch deleted as empty would lose the one that just joined.
     */
    #[DataProvider('exits')]
    public function testABatchIsNotDeletedUnderAnItemThatJoins(string $exit): void
    {
        $world = $this->world();

        foreach (range(1, 6) as $round) {
            $last = $world->item('Last '.$round, ItemState::Ready);
            $batch = $world->batch('Batch '.$round, '2026-05-10', $last)->id;
            $joiner = $world->item('Joiner '.$round, ItemState::Ready)->id;
            $outcomes = $this->race([[$exit, $last->id, '-'], ['join', $joiner, $batch]], 400_000);
            $world->entityManager->clear();
            $joined = $world->read($joiner)->batch();

            self::assertContains($outcomes, [['done', 'done'], ['NotFound', 'done']]);
            self::assertSame(null === $joined, !$world->calendar->batch($batch) instanceof EditorialBatch, 'the batch is there as long as it has an item');
            self::assertSame('NotFound' === $outcomes[0], null === $joined);
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function exits(): iterable
    {
        yield 'taken out' => ['leave'];
        yield 'withdrawn' => ['withdraw'];
        yield 'deleted' => ['remove'];
    }

    /**
     * The batch is locked before its items, whoever starts: nobody waits for the other.
     */
    public function testItemsAndTheirBatchChangedTogether(): void
    {
        $world = $this->world();
        $items = array_map(static fn (int $number): EditorialItem => $world->item('Item '.$number, ItemState::Scheduled, '2026-05-06'), range(1, 4));
        $batch = $world->batch('Batch', '2026-05-06 10:00', ...$items)->id;
        $outcomes = $this->race([['due', '-', '-'], ['publish-batch', $batch, '-'], ...array_map(static fn (EditorialItem $item): array => ['leave', $item->id, '-'], $items)]);

        self::assertSame([], array_diff($outcomes, ['0', '1', 'done', Refusal::Stale->value, Refusal::NotPending->value, Refusal::BatchItem->value, 'NotFound']), implode(' ', $outcomes));
        self::assertContains(\count(array_unique($world->states($batch))), [0, 1]);
    }

    /**
     * More people than an operation has attempts, all of whom have a change to save: nobody is turned away.
     */
    public function testManyItemsLeaveTheirBatchAtOnce(): void
    {
        $world = $this->world();
        $items = array_map(static fn (int $number): EditorialItem => $world->item('Item '.$number, ItemState::Ready), range(1, 8));
        $batch = $world->batch('Batch', null, ...$items)->id;

        self::assertSame(array_fill(0, 8, 'done'), $this->race(array_map(static fn (EditorialItem $item): array => ['leave', $item->id, '-'], $items)));
        $world->entityManager->clear();
        self::assertNull($world->calendar->batch($batch));
    }

    /**
     * An item read here, changed by another process, then changed here: it is read again under its lock.
     */
    public function testAnItemAlreadyReadIsReadAgainUnderItsLock(): void
    {
        $world = $this->world();
        $id = $world->item('One', ItemState::Ready)->id;
        $revision = $world->read($id)->revision();
        $other = new World($this->connect(), create: false);
        $other->planner->edit($id, $revision, World::input('Changed elsewhere', 'article:one'));
        $other->entityManager->getConnection()->close();

        self::assertRefused(Refusal::Stale, static fn (): mixed => $world->planner->edit($id, $revision, World::input('Mine', 'article:one')));
        self::assertSame('Changed elsewhere', $world->planner->moveTo($id, $revision + 1, ItemState::Drafting)->title);
    }

    protected function world(): World
    {
        if (!$this->world instanceof World) {
            $this->connection = $this->connect();
            $this->world = new World($this->connection);
            $this->connection->executeStatement('DROP TABLE IF EXISTS '.self::ARTICLES);
            $this->connection->executeStatement('CREATE TABLE '.self::ARTICLES.' (item VARCHAR(36) NOT NULL)');
        }

        return $this->world;
    }

    private function rows(string $table): int
    {
        return World::number($this->world()->entityManager->getConnection()->fetchOne('SELECT COUNT(*) FROM '.$table));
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
     * @param list<array{string, string, string}> $racers what each does, on what, and with what
     *
     * @return list<string> what each got, sorted
     */
    protected function race(array $racers, int $ready = 1_200_000): array
    {
        $php = new PhpExecutableFinder()->find(false);
        self::assertIsString($php);
        $barrier = sys_get_temp_dir().'/phil-editorial-race-'.bin2hex(random_bytes(8));
        $processes = [];

        foreach ($racers as $racer) {
            $process = new Process([$php, __DIR__.'/race.php', (string) getenv($this->variable()), ...$racer, $barrier]);
            $process->start();
            $processes[] = $process;
        }

        // Every racer has had the time to connect; the file sets them off together.
        usleep($ready);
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
