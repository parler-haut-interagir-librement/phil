<?php

declare(strict_types=1);

namespace Phil\UserBlocksBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use JsonException;
use Override;
use Phil\UserBlocks\Content;
use Phil\UserBlocks\Context;
use Phil\UserBlocks\Exception\InvalidUserBlock;
use Phil\UserBlocks\FilterAction;
use Phil\UserBlocks\FilterDefinition;
use Phil\UserBlocks\Interaction;
use Phil\UserBlocks\Keyword;
use Phil\UserBlocks\KeywordFilter;
use Phil\UserBlocks\Restriction;
use Phil\UserBlocks\RestrictionLevel;
use Phil\UserBlocks\Target;
use Phil\UserBlocks\TargetKind;
use Phil\UserBlocks\UserBlocks;
use Phil\UserBlocks\Visibility;
use Phil\UserBlocksBundle\Application\Exception\StoredBlockUnreadable;
use Phil\UserBlocksBundle\Application\Exception\UserBlocksBundleExceptionInterface;
use Phil\UserBlocksBundle\Infrastructure\Doctrine\DbalUserBlocksStore;
use Phil\UserBlocksBundle\Infrastructure\Doctrine\UserBlocksTables;
use Phil\UserBlocksBundle\Tests\Unit\Fixture\InsertCountingConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(DbalUserBlocksStore::class)]
#[CoversClass(StoredBlockUnreadable::class)]
final class DbalUserBlocksStoreTest extends TestCase
{
    private const string PREFIX = 'app_blocks_';

    private Connection $connection;

    private DbalUserBlocksStore $store;

    #[Override]
    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);

        foreach (UserBlocksTables::configure(Schema::editor()->create(), self::PREFIX)->toSql($this->connection->getDatabasePlatform()) as $sql) {
            $this->connection->executeStatement($sql);
        }

        $this->store = new DbalUserBlocksStore($this->connection, self::PREFIX);
    }

    public function testARestrictionComesBackWholeInUtcToTheSecond(): void
    {
        $this->store->save(new Restriction(
            'member-1',
            Target::member('member-2'),
            RestrictionLevel::Ignore,
            new DateTimeImmutable('2026-06-01 08:30:15.75', new DateTimeZone('America/Toronto')),
            new DateTimeImmutable('2026-07-01 00:00:00.5 UTC'),
        ));

        $restriction = $this->store->find('member-1', Target::member('member-2'));

        self::assertNotNull($restriction);
        self::assertSame('member-1', $restriction->owner);
        self::assertTrue(Target::member('member-2')->equals($restriction->target));
        self::assertSame(RestrictionLevel::Ignore, $restriction->level);
        self::assertSame('2026-06-01 12:30:15.000000 UTC', $restriction->since->format('Y-m-d H:i:s.u T'));
        self::assertSame('2026-07-01 00:00:00.000000 UTC', $restriction->until?->format('Y-m-d H:i:s.u T'));
        self::assertNull($this->store->find('member-1', Target::member('member-3')));
        self::assertNull($this->store->find('member-2', Target::member('member-1')));
    }

    public function testAMeasureForGoodHasNoEnd(): void
    {
        $this->store->save(new Restriction('member-1', Target::domain('example.com'), RestrictionLevel::Mute, $this->moment()));

        $restriction = $this->store->find('member-1', Target::domain('example.com'));

        self::assertNotNull($restriction);
        self::assertSame(TargetKind::Domain, $restriction->target->kind);
        self::assertSame('example.com', $restriction->target->value);
        self::assertNull($restriction->until);
    }

    public function testASaveReplacesTheMeasureOnTheSameTargetAndKeepsItsPlace(): void
    {
        $this->store->save(new Restriction('member-1', Target::member('member-2'), RestrictionLevel::Mute, $this->moment()));
        $this->store->save(new Restriction('member-1', Target::group('forum/intro'), RestrictionLevel::Ignore, $this->moment()));
        $this->store->save(new Restriction('member-1', Target::member('member-2'), RestrictionLevel::Block, $this->moment('2026-06-02'), $this->moment('2026-07-02')));
        // The same values again: MySQL counts the rows an UPDATE changes, and this one changes none.
        $this->store->save(new Restriction('member-1', Target::member('member-2'), RestrictionLevel::Block, $this->moment('2026-06-02'), $this->moment('2026-07-02')));

        $restrictions = $this->store->restrictionsOf('member-1');

        self::assertSame(['member:member-2', 'group:forum/intro'], array_map(static fn (Restriction $restriction): string => $restriction->target->key(), $restrictions));
        self::assertSame(RestrictionLevel::Block, $restrictions[0]->level);
        self::assertSame('2026-06-02', $restrictions[0]->since->format('Y-m-d'));
        self::assertSame('2026-07-02', $restrictions[0]->until?->format('Y-m-d'));
        self::assertSame(2, $this->store->countRestrictionsOf('member-1'));
        self::assertEquals(2, $this->connection->fetchOne('SELECT COUNT(*) FROM app_blocks_restriction'));
    }

    public function testAGroupWhoseNameHoldsColonsComesBackWhole(): void
    {
        $this->store->save(new Restriction('member-1', Target::group('course:intro:week-1'), RestrictionLevel::Ignore, $this->moment()));

        self::assertSame('course:intro:week-1', $this->store->restrictionsOf('member-1')[0]->target->value);
    }

    public function testASaveUpdatesTheRowItFindsWithoutInserting(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true, 'wrapperClass' => InsertCountingConnection::class]);
        self::assertInstanceOf(InsertCountingConnection::class, $connection);

        foreach (UserBlocksTables::configure(Schema::editor()->create())->toSql($connection->getDatabasePlatform()) as $sql) {
            $connection->executeStatement($sql);
        }

        $store = new DbalUserBlocksStore($connection);
        $store->save(new Restriction('member-1', Target::member('member-2'), RestrictionLevel::Mute, $this->moment()));
        $store->save(new Restriction('member-1', Target::member('member-2'), RestrictionLevel::Block, $this->moment()));
        $store->saveFilter($this->filter('A', 'member-1', 'one'));
        $store->saveFilter($this->filter('A', 'member-1', 'one again'));

        self::assertSame(2, $connection->inserts);
        self::assertSame(RestrictionLevel::Block, $store->find('member-1', Target::member('member-2'))?->level);
        self::assertSame('one again', $store->findFilter('member-1', $this->id('A'))?->definition->title);
    }

    public function testTheCountIsReadFromTheTextAServerAnswers(): void
    {
        $connection = self::createStub(Connection::class);
        $connection->method('fetchOne')->willReturn('3');

        self::assertSame(3, new DbalUserBlocksStore($connection, self::PREFIX)->countRestrictionsOf('member-1'));
    }

    public function testACountThatIsNotANumberIsNone(): void
    {
        $connection = self::createStub(Connection::class);
        $connection->method('fetchOne')->willReturn(false);

        self::assertSame(0, new DbalUserBlocksStore($connection, self::PREFIX)->countRestrictionsOf('member-1'));
    }

    public function testAMeasureEndingIsTurnedIntoOneForGood(): void
    {
        $this->store->save(new Restriction('member-1', Target::member('member-2'), RestrictionLevel::Mute, $this->moment(), $this->moment('2026-07-01')));
        $this->store->save(new Restriction('member-1', Target::member('member-2'), RestrictionLevel::Mute, $this->moment()));

        self::assertNull($this->store->find('member-1', Target::member('member-2'))?->until);
    }

    public function testRemoveLiftsOneMeasureOnly(): void
    {
        $this->store->save(new Restriction('member-1', Target::member('member-2'), RestrictionLevel::Mute, $this->moment()));
        $this->store->save(new Restriction('member-1', Target::member('member-3'), RestrictionLevel::Mute, $this->moment()));
        $this->store->save(new Restriction('member-2', Target::member('member-1'), RestrictionLevel::Mute, $this->moment()));
        $this->store->save(new Restriction('member-3', Target::member('member-2'), RestrictionLevel::Mute, $this->moment()));

        $this->store->remove('member-1', Target::member('member-2'));
        $this->store->remove('member-1', Target::member('member-9'));

        self::assertNull($this->store->find('member-1', Target::member('member-2')));
        self::assertNotNull($this->store->find('member-1', Target::member('member-3')));
        self::assertNotNull($this->store->find('member-2', Target::member('member-1')));
        self::assertNotNull($this->store->find('member-3', Target::member('member-2')));
        self::assertSame(0, $this->store->countRestrictionsOf('member-9'));
        self::assertSame([], $this->store->restrictionsOf('member-9'));
    }

    public function testBetweenGivesTheMeasuresOfBothMembersOnEachOtherOnly(): void
    {
        $this->store->save(new Restriction('member-1', Target::member('member-2'), RestrictionLevel::Ignore, $this->moment()));
        $this->store->save(new Restriction('member-2', Target::member('member-1'), RestrictionLevel::Block, $this->moment()));
        $this->store->save(new Restriction('member-1', Target::member('member-3'), RestrictionLevel::Block, $this->moment()));
        $this->store->save(new Restriction('member-3', Target::member('member-2'), RestrictionLevel::Block, $this->moment()));
        $this->store->save(new Restriction('member-2', Target::group('member-1'), RestrictionLevel::Ignore, $this->moment()));

        $between = $this->store->between('member-1', 'member-2');

        self::assertSame([['member-1', 'member:member-2'], ['member-2', 'member:member-1']], array_map(static fn (Restriction $restriction): array => [$restriction->owner, $restriction->target->key()], $between));
        self::assertSame([], $this->store->between('member-2', 'member-4'));
    }

    public function testRestrictionsOnGivesWhatTheseOwnersHoldOnTheseTargets(): void
    {
        $this->store->save(new Restriction('member-1', Target::member('author'), RestrictionLevel::Mute, $this->moment()));
        $this->store->save(new Restriction('member-2', Target::domain('example.com'), RestrictionLevel::Ignore, $this->moment()));
        $this->store->save(new Restriction('member-3', Target::member('author'), RestrictionLevel::Mute, $this->moment()));
        $this->store->save(new Restriction('member-2', Target::member('someone'), RestrictionLevel::Mute, $this->moment()));

        $found = $this->store->restrictionsOn(
            [Target::member('author'), Target::domain('example.com'), Target::member('author')],
            ['member-1', 'member-2', 'member-1'],
        );

        self::assertSame([['member-1', 'member:author'], ['member-2', 'domain:example.com']], array_map(static fn (Restriction $restriction): array => [$restriction->owner, $restriction->target->key()], $found));
        self::assertSame([], $this->store->restrictionsOn([], ['member-1']));
        self::assertSame([], $this->store->restrictionsOn([Target::member('author')], []));
    }

    public function testAKeywordFilterComesBackWhole(): void
    {
        $definition = new FilterDefinition('Spoilers — saison 2', [new Keyword('Épisode 9'), new Keyword('fin/finale', false)], [Context::Feed, Context::Notifications], FilterAction::Hide, 3600);
        $this->store->saveFilter(new KeywordFilter('01JD5Z0000000000000000000A', 'member-1', $definition, $this->moment('2026-06-01 10:00:00'), $this->moment('2026-06-01 11:00:00')));

        $filter = $this->store->findFilter('member-1', '01JD5Z0000000000000000000A');

        self::assertNotNull($filter);
        self::assertSame('01JD5Z0000000000000000000A', $filter->id);
        self::assertSame('member-1', $filter->owner);
        self::assertEquals($definition, $filter->definition);
        self::assertSame('2026-06-01 10:00:00 UTC', $filter->since->format('Y-m-d H:i:s T'));
        self::assertSame('2026-06-01 11:00:00 UTC', $filter->until?->format('Y-m-d H:i:s T'));
        self::assertTrue($filter->matches('Après l’épisode 9, tout change'));
        self::assertSame('{"title":"Spoilers — saison 2","keywords":[{"keyword":"Épisode 9","whole_word":true},{"keyword":"fin/finale","whole_word":false}],"contexts":["feed","notifications"],"action":"hide","expires_in":3600}', $this->connection->fetchOne('SELECT definition FROM app_blocks_filter'));
        self::assertNull($this->store->findFilter('member-2', '01JD5Z0000000000000000000A'));
        self::assertNull($this->store->findFilter('member-1', '01JD5Z0000000000000000000B'));
    }

    public function testAFilterSavedAgainIsReplacedInItsPlace(): void
    {
        $this->store->saveFilter($this->filter('A', 'member-1', 'first'));
        $this->store->saveFilter($this->filter('B', 'member-1', 'second'));
        $this->store->saveFilter($this->filter('A', 'member-1', 'first again', $this->moment('2026-08-01')));
        $this->store->saveFilter($this->filter('A', 'member-1', 'first again', $this->moment('2026-08-01')));
        $this->store->saveFilter($this->filter('A', 'member-2', 'theirs'));

        $filters = $this->store->filtersOf('member-1');

        self::assertSame(['first again', 'second'], array_map(static fn (KeywordFilter $filter): string => $filter->definition->title, $filters));
        self::assertSame('2026-08-01', $filters[0]->until?->format('Y-m-d'));
        self::assertNull($filters[1]->until);
        self::assertSame([], $this->store->filtersOf('member-9'));
    }

    public function testFiltersForGivesTheFiltersOfTheseMembers(): void
    {
        $this->store->saveFilter($this->filter('A', 'member-1', 'one'));
        $this->store->saveFilter($this->filter('B', 'member-2', 'two'));
        $this->store->saveFilter($this->filter('C', 'member-3', 'three'));
        $this->store->saveFilter($this->filter('D', 'member-1', 'four'));

        self::assertSame(['one', 'two', 'four'], array_map(static fn (KeywordFilter $filter): string => $filter->definition->title, $this->store->filtersFor(['member-2', 'member-1', 'member-2'])));
        self::assertSame([], $this->store->filtersFor([]));
    }

    public function testRemoveFilterRemovesOneFilterOfOneMember(): void
    {
        $this->store->saveFilter($this->filter('A', 'member-1', 'one'));
        $this->store->saveFilter($this->filter('A', 'member-2', 'two'));

        $this->store->removeFilter('member-1', $this->id('A'));

        self::assertNull($this->store->findFilter('member-1', $this->id('A')));
        self::assertNotNull($this->store->findFilter('member-2', $this->id('A')));
    }

    public function testForgetRemovesWhatTheMemberHoldsWhatIsHeldOnThemAndTheirFilters(): void
    {
        $this->store->save(new Restriction('member-1', Target::member('member-2'), RestrictionLevel::Mute, $this->moment()));
        $this->store->save(new Restriction('member-1', Target::group('forum'), RestrictionLevel::Mute, $this->moment()));
        $this->store->save(new Restriction('member-2', Target::member('member-1'), RestrictionLevel::Block, $this->moment()));
        $this->store->save(new Restriction('member-2', Target::group('member-1'), RestrictionLevel::Ignore, $this->moment()));
        $this->store->save(new Restriction('member-3', Target::member('member-2'), RestrictionLevel::Block, $this->moment()));
        $this->store->saveFilter($this->filter('A', 'member-1', 'one'));
        $this->store->saveFilter($this->filter('B', 'member-2', 'two'));

        $this->store->forget('member-1');
        $this->store->forget('member-1');

        self::assertSame([], $this->store->restrictionsOf('member-1'));
        self::assertSame(['group:member-1'], array_map(static fn (Restriction $restriction): string => $restriction->target->key(), $this->store->restrictionsOf('member-2')));
        self::assertCount(1, $this->store->restrictionsOf('member-3'));
        self::assertSame([], $this->store->filtersOf('member-1'));
        self::assertCount(1, $this->store->filtersOf('member-2'));
    }

    public function testThePurgeRemovesWhatEndedAtThatMomentOrBefore(): void
    {
        $now = $this->moment('2026-06-10 12:00:00');
        $this->store->save(new Restriction('member-1', Target::member('member-2'), RestrictionLevel::Mute, $this->moment(), $this->moment('2026-06-10 11:59:59')));
        $this->store->save(new Restriction('member-1', Target::member('member-3'), RestrictionLevel::Mute, $this->moment(), $now));
        $this->store->save(new Restriction('member-1', Target::member('member-4'), RestrictionLevel::Mute, $this->moment(), $this->moment('2026-06-10 12:00:01')));
        $this->store->save(new Restriction('member-1', Target::member('member-5'), RestrictionLevel::Mute, $this->moment()));
        $this->store->saveFilter($this->filter('A', 'member-1', 'ended', $now));
        $this->store->saveFilter($this->filter('B', 'member-1', 'running', $this->moment('2026-06-11')));
        $this->store->saveFilter($this->filter('C', 'member-1', 'for good'));

        self::assertSame(3, $this->store->purgeExpired($this->moment('2026-06-10 12:00:00.5')));
        self::assertSame(['member:member-4', 'member:member-5'], array_map(static fn (Restriction $restriction): string => $restriction->target->key(), $this->store->restrictionsOf('member-1')));
        self::assertSame(['running', 'for good'], array_map(static fn (KeywordFilter $filter): string => $filter->definition->title, $this->store->filtersOf('member-1')));
        self::assertSame(0, $this->store->purgeExpired($now));
    }

    public function testKeysThatDifferByCaseAreKeptApart(): void
    {
        $this->store->save(new Restriction('Member-1', Target::member('member-2'), RestrictionLevel::Mute, $this->moment()));
        $this->store->save(new Restriction('member-1', Target::member('Member-2'), RestrictionLevel::Block, $this->moment()));

        self::assertSame(RestrictionLevel::Mute, $this->store->find('Member-1', Target::member('member-2'))?->level);
        self::assertSame(RestrictionLevel::Block, $this->store->find('member-1', Target::member('Member-2'))?->level);
        self::assertNull($this->store->find('member-1', Target::member('member-2')));
    }

    public function testTheLibraryAnswersItsThreeQuestionsFromTheStore(): void
    {
        $clock = new MockClock('2026-06-01 10:00:00 UTC');
        $blocks = new UserBlocks($this->store, $clock);
        $blocks->block('member-1', 'member-2');
        $blocks->ignore('member-3', 'author', new DateTimeImmutable('2026-06-01 11:00:00 UTC'));
        $blocks->restrict('member-4', Target::domain('example.com'), RestrictionLevel::Mute);
        $blocks->addFilter('member-5', new FilterDefinition('No spoilers', [new Keyword('finale')], [Context::Notifications], FilterAction::Hide));

        self::assertFalse($blocks->canInteract('member-2', 'member-1', Interaction::Mention));
        self::assertTrue($blocks->canInteract('member-2', 'member-3', Interaction::Mention));
        $content = new Content('author', 'The finale', domains: ['news.example.com']);
        self::assertSame(['member-6'], $blocks->recipientsToNotify($content, ['member-3', 'member-4', 'member-5', 'member-6']));
        self::assertSame(Visibility::Hide, $blocks->viewerFilter('member-3')->decide($content, Context::Feed)->visibility);

        $clock->modify('+1 hour');
        self::assertSame(1, $blocks->purgeExpired());
        self::assertSame(Visibility::Show, $blocks->viewerFilter('member-3')->decide($content, Context::Feed)->visibility);
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function unreadableRestrictions(): iterable
    {
        yield 'an unknown level' => ['level', 'forever', 'level'];
        yield 'a target without a kind' => ['target', 'member-2', 'target'];
        yield 'a target of an unknown kind' => ['target', 'planet:mars', 'target'];
        yield 'a target the library refuses' => ['target', 'domain:not a host', 'target'];
        yield 'an instant the bundle does not write' => ['since', 'yesterday', 'since'];
        yield 'an end the bundle does not write' => ['ends_at', 'tomorrow', 'ends_at'];
    }

    #[DataProvider('unreadableRestrictions')]
    public function testARestrictionTheBundleDidNotWriteIsRefused(string $column, string $value, string $named): void
    {
        $this->store->save(new Restriction('member-1', Target::member('member-2'), RestrictionLevel::Mute, $this->moment(), $this->moment('2026-07-01')));
        $this->connection->executeStatement('UPDATE app_blocks_restriction SET '.$column.' = ?', [$value]);

        try {
            $this->store->restrictionsOf('member-1');
            self::fail('The row is read.');
        } catch (StoredBlockUnreadable $storedBlockUnreadable) {
            self::assertInstanceOf(UserBlocksBundleExceptionInterface::class, $storedBlockUnreadable);
            self::assertSame(\sprintf('The column "%s" of the table "app_blocks_restriction" holds a value the bundle does not write.', $named), $storedBlockUnreadable->getMessage());
        }
    }

    public function testAnOwnerThatIsNotTextIsRefused(): void
    {
        $this->expectExceptionObject(StoredBlockUnreadable::column('app_blocks_restriction', 'owner'));

        new DbalUserBlocksStore($this->oneRowConnection(['owner' => 7, 'target' => 'member:member-2', 'level' => 'mute', 'since' => '2026-06-01 00:00:00', 'ends_at' => null]), self::PREFIX)
            ->find('member-1', Target::member('member-2'));
    }

    public function testATargetTheLibraryRefusesKeepsTheReason(): void
    {
        $this->store->save(new Restriction('member-1', Target::member('member-2'), RestrictionLevel::Mute, $this->moment()));
        $this->connection->executeStatement("UPDATE app_blocks_restriction SET target = 'group:-bad'");

        try {
            $this->store->find('member-1', Target::group('-bad'));
            self::fail('The library reads the target.');
        } catch (InvalidUserBlock $invalidUserBlock) {
            self::assertStringContainsString('A group is', $invalidUserBlock->getMessage());
        }

        try {
            $this->store->restrictionsOf('member-1');
            self::fail('The row is read.');
        } catch (StoredBlockUnreadable $storedBlockUnreadable) {
            self::assertInstanceOf(InvalidUserBlock::class, $storedBlockUnreadable->getPrevious());
        }
    }

    /**
     * @return iterable<string, array{string, class-string|null}>
     */
    public static function unreadableDefinitions(): iterable
    {
        yield 'not JSON' => ['{"title":', JsonException::class];
        yield 'deeper than a definition can be' => [str_repeat('[', 8).str_repeat(']', 8), JsonException::class];
        yield 'as deep as the reading goes' => [str_repeat('[', 7).str_repeat(']', 7), InvalidUserBlock::class];
        yield 'not an object' => ['"Spoilers"', InvalidUserBlock::class];
        yield 'a definition the library refuses' => ['{"title":"Spoilers","keywords":[],"contexts":["feed"]}', InvalidUserBlock::class];
    }

    /**
     * @param class-string $previous
     */
    #[DataProvider('unreadableDefinitions')]
    public function testADefinitionTheBundleDidNotWriteIsRefused(string $json, string $previous): void
    {
        $this->store->saveFilter($this->filter('A', 'member-1', 'one'));
        $this->connection->executeStatement('UPDATE app_blocks_filter SET definition = ?', [$json]);

        try {
            $this->store->filtersOf('member-1');
            self::fail('The row is read.');
        } catch (StoredBlockUnreadable $storedBlockUnreadable) {
            self::assertSame('The column "definition" of the table "app_blocks_filter" holds a value the bundle does not write.', $storedBlockUnreadable->getMessage());
            self::assertInstanceOf($previous, $storedBlockUnreadable->getPrevious());
        }
    }

    public function testAFilterInstantTheBundleDidNotWriteIsRefused(): void
    {
        $this->store->saveFilter($this->filter('A', 'member-1', 'one', $this->moment('2026-07-01')));
        $this->connection->executeStatement("UPDATE app_blocks_filter SET ends_at = 'soon'");

        $this->expectExceptionObject(StoredBlockUnreadable::column('app_blocks_filter', 'ends_at'));

        $this->store->findFilter('member-1', $this->id('A'));
    }

    public function testTheDefaultPrefix(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);

        foreach (UserBlocksTables::configure(Schema::editor()->create())->toSql($connection->getDatabasePlatform()) as $sql) {
            $connection->executeStatement($sql);
        }

        new DbalUserBlocksStore($connection)->save(new Restriction('member-1', Target::member('member-2'), RestrictionLevel::Mute, $this->moment()));

        self::assertEquals(1, $connection->fetchOne('SELECT COUNT(*) FROM phil_user_blocks_restriction'));
    }

    /**
     * A connection whose one row is given, for the values SQLite never returns.
     *
     * @param array<string, mixed> $row
     */
    private function oneRowConnection(array $row): Connection
    {
        $connection = self::createStub(Connection::class);
        $connection->method('fetchAssociative')->willReturn($row);

        return $connection;
    }

    private function filter(string $letter, string $owner, string $title, ?DateTimeImmutable $until = null): KeywordFilter
    {
        return new KeywordFilter($this->id($letter), $owner, new FilterDefinition($title, [new Keyword('spoiler')], [Context::Feed]), $this->moment(), $until);
    }

    private function id(string $letter): string
    {
        return '01JD5Z000000000000000000'.$letter.$letter;
    }

    private function moment(string $at = '2026-06-01 00:00:00'): DateTimeImmutable
    {
        return new DateTimeImmutable($at, new DateTimeZone('UTC'));
    }
}
