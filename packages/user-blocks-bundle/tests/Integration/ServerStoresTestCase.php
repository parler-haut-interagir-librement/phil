<?php

declare(strict_types=1);

namespace Phil\UserBlocksBundle\Tests\Integration;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Tools\DsnParser;
use Override;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\UserBlocks\Content;
use Phil\UserBlocks\Context;
use Phil\UserBlocks\FilterAction;
use Phil\UserBlocks\FilterDefinition;
use Phil\UserBlocks\Interaction;
use Phil\UserBlocks\Keyword;
use Phil\UserBlocks\KeywordFilter;
use Phil\UserBlocks\Restriction;
use Phil\UserBlocks\RestrictionLevel;
use Phil\UserBlocks\Target;
use Phil\UserBlocks\UserBlocks;
use Phil\UserBlocksBundle\Application\InstanceBlock;
use Phil\UserBlocksBundle\Infrastructure\Doctrine\DbalInstanceBlocksStore;
use Phil\UserBlocksBundle\Infrastructure\Doctrine\DbalUserBlocksStore;
use Phil\UserBlocksBundle\Infrastructure\Doctrine\UserBlocksTables;
use Phil\UserBlocksBundle\Infrastructure\Privacy\UserBlocksPrivacy;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * The store on a real server read from the environment: instants in UTC to the second, a save that changes nothing,
 * keys that differ by case or accent kept apart, a filter in JSON with accents, the three questions of the library,
 * the purge, the export and the erasure of a member, and the measures of the instance with their lifts.
 */
abstract class ServerStoresTestCase extends TestCase
{
    /** The tables of these tests only, since the server is shared with the tests of other packages. */
    protected const string PREFIX = 'phil_user_blocks_it_';

    private ?Connection $connection = null;

    /**
     * The variable of the server's URL.
     */
    abstract protected function variable(): string;

    public function testARestrictionComesBackWholeInUtcToTheSecond(): void
    {
        $store = $this->store();
        $store->save(new Restriction(
            'member-1',
            Target::domain('example.com'),
            RestrictionLevel::Ignore,
            new DateTimeImmutable('2026-06-01 08:30:15.75', new DateTimeZone('America/Toronto')),
            new DateTimeImmutable('2026-07-01 00:00:00 UTC'),
        ));

        $restriction = $store->find('member-1', Target::domain('example.com'));

        self::assertNotNull($restriction);
        self::assertSame(RestrictionLevel::Ignore, $restriction->level);
        self::assertSame('2026-06-01 12:30:15.000000 UTC', $restriction->since->format('Y-m-d H:i:s.u T'));
        self::assertSame('2026-07-01 00:00:00 UTC', $restriction->until?->format('Y-m-d H:i:s T'));
    }

    public function testSavingTheSameMeasureTwiceKeepsOneRowAndAChangeReplacesIt(): void
    {
        $store = $this->store();
        $restriction = new Restriction('member-1', Target::member('member-2'), RestrictionLevel::Mute, new DateTimeImmutable('2026-06-01 00:00:00 UTC'));

        // MySQL counts the rows an UPDATE changes, not those it matches: the second save inserts, and the key refuses.
        $store->save($restriction);
        $store->save($restriction);
        $store->save(new Restriction('member-1', Target::member('member-2'), RestrictionLevel::Block, new DateTimeImmutable('2026-06-05 00:00:00 UTC')));

        self::assertSame(RestrictionLevel::Block, $store->find('member-1', Target::member('member-2'))?->level);
        self::assertEquals(1, $this->connection()->fetchOne('SELECT COUNT(*) FROM '.UserBlocksTables::restrictions(self::PREFIX)));
    }

    public function testASaveThatChangesNothingKeepsTheApplicationsTransactionAlive(): void
    {
        $store = $this->store();
        $restriction = new Restriction('member-1', Target::member('member-2'), RestrictionLevel::Mute, new DateTimeImmutable('2026-06-01 00:00:00 UTC'));
        $filter = new KeywordFilter('01JD5Z0000000000000000000A', 'member-1', new FilterDefinition('Spoilers', [new Keyword('finale')], [Context::Feed]), new DateTimeImmutable('2026-06-01 00:00:00 UTC'));
        $store->save($restriction);
        $store->saveFilter($filter);

        $this->connection()->transactional(static function () use ($store, $restriction, $filter): void {
            $store->save($restriction);
            $store->saveFilter($filter);
            $store->save(new Restriction('member-1', Target::member('member-3'), RestrictionLevel::Mute, new DateTimeImmutable('2026-06-01 00:00:00 UTC')));
        });

        self::assertCount(2, $store->restrictionsOf('member-1'));
        self::assertCount(1, $store->filtersOf('member-1'));
    }

    public function testKeysThatDifferByCaseOrAccentAreKeptApart(): void
    {
        $store = $this->store();
        $store->save(new Restriction('member-é', Target::member('Member-2'), RestrictionLevel::Mute, new DateTimeImmutable('2026-06-01 00:00:00 UTC')));
        $store->save(new Restriction('member-e', Target::member('member-2'), RestrictionLevel::Block, new DateTimeImmutable('2026-06-01 00:00:00 UTC')));
        $store->save(new Restriction('Member-E', Target::member('member-2'), RestrictionLevel::Ignore, new DateTimeImmutable('2026-06-01 00:00:00 UTC')));

        self::assertSame(RestrictionLevel::Mute, $store->find('member-é', Target::member('Member-2'))?->level);
        self::assertNull($store->find('member-é', Target::member('member-2')));
        self::assertSame(RestrictionLevel::Block, $store->find('member-e', Target::member('member-2'))?->level);
        self::assertSame(RestrictionLevel::Ignore, $store->find('Member-E', Target::member('member-2'))?->level);
        self::assertSame(1, $store->countRestrictionsOf('member-e'));
    }

    public function testAFilterWithAccentsComesBackWhole(): void
    {
        $store = $this->store();
        $definition = new FilterDefinition('Divulgâcheurs « saison 2 »', [new Keyword('Épisode 9'), new Keyword('fin', false)], [Context::Feed, Context::Messages], FilterAction::Hide, 3600);
        $store->saveFilter(new KeywordFilter('01JD5Z0000000000000000000A', 'member-1', $definition, new DateTimeImmutable('2026-06-01 10:00:00 UTC'), new DateTimeImmutable('2026-06-01 11:00:00 UTC')));

        $filter = $store->findFilter('member-1', '01JD5Z0000000000000000000A');

        self::assertNotNull($filter);
        self::assertEquals($definition, $filter->definition);
        self::assertSame('2026-06-01 11:00:00 UTC', $filter->until?->format('Y-m-d H:i:s T'));
        self::assertNull($store->findFilter('member-1', '01jd5z0000000000000000000a'));
    }

    public function testTheLibraryAsksItsThreeQuestionsAndPurges(): void
    {
        $clock = new MockClock('2026-06-01 10:00:00 UTC');
        $blocks = new UserBlocks($this->store(), $clock);
        $blocks->block('member-1', 'member-2');
        $blocks->ignore('member-3', 'author', new DateTimeImmutable('2026-06-01 11:00:00 UTC'));
        $blocks->restrict('member-4', Target::domain('example.com'), RestrictionLevel::Mute);
        $blocks->addFilter('member-5', new FilterDefinition('No spoilers', [new Keyword('finale')], [Context::Notifications], FilterAction::Hide, 1800));

        $content = new Content('author', 'The finale', domains: ['news.example.com']);

        self::assertFalse($blocks->canInteract('member-2', 'member-1', Interaction::Mention));
        self::assertSame(['member-6'], $blocks->recipientsToNotify($content, ['member-3', 'member-4', 'member-5', 'member-6']));

        $clock->modify('+1 hour');

        self::assertSame(2, $blocks->purgeExpired());
        self::assertSame(['member-3', 'member-5', 'member-6'], $blocks->recipientsToNotify($content, ['member-3', 'member-4', 'member-5', 'member-6']));
    }

    public function testTheExportAndTheErasureOfAMember(): void
    {
        $store = $this->store();
        $blocks = new UserBlocks($store, new MockClock('2026-06-01 10:00:00 UTC'));
        $blocks->block('member-1', 'member-2');
        $blocks->ignore('member-3', 'member-1');
        $blocks->mute('member-3', 'member-2');
        $blocks->addFilter('member-1', new FilterDefinition('Spoilers', [new Keyword('finale')], [Context::Feed]));

        $privacy = new UserBlocksPrivacy($store, self::PREFIX);

        $export = $privacy->export(DataSubject::fromString('member-1'));

        self::assertSame([['kind' => 'member', 'target' => 'member-2', 'level' => 'block', 'since' => '2026-06-01T10:00:00+00:00', 'until' => null]], $export['restrictions'] ?? null);
        self::assertIsArray($export['keyword_filters'] ?? null);
        self::assertCount(1, $export['keyword_filters']);

        $report = $privacy->erase(DataSubject::fromString('member-1'));

        self::assertEquals([UserBlocksTables::restrictions(self::PREFIX) => ErasureEffect::Deleted, UserBlocksTables::filters(self::PREFIX) => ErasureEffect::Deleted], $report->effects);
        self::assertSame([], $privacy->export(DataSubject::fromString('member-1')));
        self::assertSame(['member:member-2'], array_map(static fn (Restriction $restriction): string => $restriction->target->key(), $store->restrictionsOf('member-3')));
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->connection?->close();
        $this->connection = null;
    }

    protected function connection(): Connection
    {
        if ($this->connection instanceof Connection) {
            return $this->connection;
        }

        $url = getenv($this->variable());

        if (!\is_string($url) || '' === $url) {
            self::markTestSkipped(\sprintf('Set %s to run this test against a real server (phil-dev services up).', $this->variable()));
        }

        $connection = DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url));
        $this->connection = $connection;
        $schema = UserBlocksTables::configure(Schema::editor()->create(), self::PREFIX, $connection->getDatabasePlatform());

        foreach ($schema->getTables() as $table) {
            $connection->executeStatement('DROP TABLE IF EXISTS '.$table->getObjectName()->toString());
        }

        $manager = $connection->createSchemaManager();

        foreach ($schema->getTables() as $table) {
            $manager->createTable($table);
        }

        return $connection;
    }

    public function testTheMeasuresOfTheInstanceAndTheirLiftsKeepTheirKeysApart(): void
    {
        $instance = new DbalInstanceBlocksStore($this->connection(), self::PREFIX);
        $since = new DateTimeImmutable('2026-06-01 10:00:00.75 UTC');

        $this->connection()->transactional(static function () use ($instance, $since): void {
            $instance->save(new InstanceBlock(Target::group('Trolls'), RestrictionLevel::Mute, $since));
            $instance->save(new InstanceBlock(Target::group('trolls'), RestrictionLevel::Ignore, $since));
            $instance->save(new InstanceBlock(Target::group('Trolls'), RestrictionLevel::Ignore, $since));
            $instance->lift('member-é', Target::group('Trolls'));
            $instance->lift('member-é', Target::group('Trolls'));
            $instance->lift('member-e', Target::group('trolls'));
        });

        self::assertSame(['group:Trolls', 'group:trolls'], array_map(static fn (InstanceBlock $block): string => $block->target->key(), $instance->all()));
        self::assertSame(RestrictionLevel::Ignore, $instance->all()[0]->level);
        self::assertEquals(new DateTimeImmutable('2026-06-01 10:00:00 UTC'), $instance->all()[0]->since);
        self::assertSame(['member-é' => ['group:Trolls'], 'member-e' => ['group:trolls']], $instance->liftedBy(['member-é', 'member-e', 'Member-E']));

        $instance->remove(Target::group('Trolls'));
        $instance->forget('member-e');

        self::assertCount(1, $instance->all());
        self::assertSame([], $instance->liftedBy(['member-é', 'member-e']));
    }

    private function store(): DbalUserBlocksStore
    {
        return new DbalUserBlocksStore($this->connection(), self::PREFIX);
    }
}
