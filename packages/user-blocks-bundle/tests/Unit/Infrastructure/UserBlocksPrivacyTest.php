<?php

declare(strict_types=1);

namespace Phil\UserBlocksBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Override;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\UserBlocks\Context;
use Phil\UserBlocks\FilterAction;
use Phil\UserBlocks\FilterDefinition;
use Phil\UserBlocks\Keyword;
use Phil\UserBlocks\RestrictionLevel;
use Phil\UserBlocks\Target;
use Phil\UserBlocks\UserBlocks;
use Phil\UserBlocksBundle\Infrastructure\Doctrine\DbalUserBlocksStore;
use Phil\UserBlocksBundle\Infrastructure\Doctrine\UserBlocksTables;
use Phil\UserBlocksBundle\Infrastructure\Memory\InMemoryInstanceBlocksStore;
use Phil\UserBlocksBundle\Infrastructure\Privacy\UserBlocksPrivacy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(UserBlocksPrivacy::class)]
final class UserBlocksPrivacyTest extends TestCase
{
    private Connection $connection;

    private DbalUserBlocksStore $store;

    private UserBlocks $blocks;

    private string $filter = '';

    private string $other = '';

    #[Override]
    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);

        foreach (UserBlocksTables::configure(Schema::editor()->create(), 'app_blocks_')->toSql($this->connection->getDatabasePlatform()) as $sql) {
            $this->connection->executeStatement($sql);
        }

        $this->store = new DbalUserBlocksStore($this->connection, 'app_blocks_');
        $this->blocks = new UserBlocks($this->store, new MockClock('2026-06-01 10:00:00 UTC'));
    }

    public function testTheModule(): void
    {
        self::assertSame('user_blocks', $this->privacy()->module()->value);
        self::assertSame(UserBlocksPrivacy::MODULE, $this->privacy()->module()->value);
    }

    public function testTheExportGivesTheMeasuresTheMemberHoldsAndTheirFiltersNeverTheMeasuresOnThem(): void
    {
        $this->world();

        self::assertSame([
            'restrictions' => [
                ['kind' => 'member', 'target' => 'member-2', 'level' => 'block', 'since' => '2026-06-01T10:00:00+00:00', 'until' => null],
                ['kind' => 'domain', 'target' => 'example.com', 'level' => 'mute', 'since' => '2026-06-01T10:00:00+00:00', 'until' => '2026-07-01T00:00:00+00:00'],
            ],
            'keyword_filters' => [
                [
                    'id' => $this->filter,
                    'since' => '2026-06-01T10:00:00+00:00',
                    'until' => '2026-06-01T11:00:00+00:00',
                    'title' => 'Spoilers',
                    'keywords' => [['keyword' => 'finale', 'whole_word' => true]],
                    'contexts' => ['feed'],
                    'action' => 'hide',
                    'expires_in' => 3600,
                ],
                [
                    'id' => $this->other,
                    'since' => '2026-06-01T10:00:00+00:00',
                    'until' => null,
                    'title' => 'Politics',
                    'keywords' => [['keyword' => 'election', 'whole_word' => false]],
                    'contexts' => ['notifications'],
                    'action' => 'warn',
                    'expires_in' => null,
                ],
            ],
        ], $this->privacy()->export(DataSubject::fromString('member-1')));
    }

    public function testTheExportOfAMemberWhoHoldsNothingIsEmpty(): void
    {
        $this->world();

        self::assertSame([], $this->privacy()->export(DataSubject::fromString('member-2')));
        self::assertSame([], $this->privacy()->export(DataSubject::fromString('someone@example.com')));
    }

    public function testTheExportLeavesOutAnEmptyPart(): void
    {
        $this->blocks->mute('member-1', 'member-2');

        self::assertSame(['restrictions'], array_keys($this->privacy()->export(DataSubject::fromString('member-1'))));
    }

    public function testTheErasureDeletesWhatTheMemberHoldsWhatIsHeldOnThemAndTheirFiltersAgainAndAgain(): void
    {
        $this->world();

        $report = $this->privacy()->erase(DataSubject::fromString('member-1'));
        $again = $this->privacy()->erase(DataSubject::fromString('member-1'));

        self::assertSame('user_blocks', $report->module->value);
        self::assertEquals(['app_blocks_restriction' => ErasureEffect::Deleted, 'app_blocks_filter' => ErasureEffect::Deleted], $report->effects);
        self::assertEquals($report, $again);
        self::assertSame([], $this->store->restrictionsOf('member-1'));
        self::assertSame([], $this->store->filtersOf('member-1'));
        self::assertSame([], $this->store->restrictionsOf('member-3'));
        self::assertCount(1, $this->store->restrictionsOf('member-4'));
    }

    public function testTheMeasuresOfTheInstanceTheMemberLiftedAreExportedThenErased(): void
    {
        $lifts = new InMemoryInstanceBlocksStore();
        $lifts->lift('member-1', Target::domain('spam.example'));
        $lifts->lift('member-1', Target::group('guild:north'));
        $lifts->lift('member-2', Target::group('trolls'));

        $privacy = new UserBlocksPrivacy($this->store, 'app_blocks_', $lifts);

        self::assertSame(['instance_lifts' => [['kind' => 'domain', 'target' => 'spam.example'], ['kind' => 'group', 'target' => 'guild:north']]], $privacy->export(DataSubject::fromString('member-1')));
        self::assertSame([], $privacy->export(DataSubject::fromString('member-3')));
        self::assertEquals([
            'app_blocks_restriction' => ErasureEffect::Deleted,
            'app_blocks_filter' => ErasureEffect::Deleted,
            'app_blocks_instance_lift' => ErasureEffect::Deleted,
        ], $privacy->erase(DataSubject::fromString('member-1'))->effects);
        self::assertSame(['member-2' => ['group:trolls']], $lifts->liftedBy(['member-1', 'member-2']));
    }

    public function testAnIdentifierNoMemberCanHaveErasesNothing(): void
    {
        $this->world();

        $report = $this->privacy()->erase(DataSubject::fromString('someone@example.com'));

        self::assertSame('user_blocks', $report->module->value);
        self::assertEquals(4, $this->connection->fetchOne('SELECT COUNT(*) FROM app_blocks_restriction'));
    }

    public function testTheDefaultPrefixNamesTheDefaultTables(): void
    {
        self::assertEquals(
            ['phil_user_blocks_restriction' => ErasureEffect::Deleted, 'phil_user_blocks_filter' => ErasureEffect::Deleted],
            new UserBlocksPrivacy($this->store)->erase(DataSubject::fromString('member-9'))->effects,
        );
    }

    private function world(): void
    {
        $this->blocks->block('member-1', 'member-2');
        $this->blocks->restrict('member-1', Target::domain('example.com'), RestrictionLevel::Mute, new DateTimeImmutable('2026-07-01 00:00:00 UTC'));
        $this->blocks->ignore('member-3', 'member-1');
        $this->blocks->mute('member-4', 'member-2');

        $this->filter = $this->blocks->addFilter('member-1', new FilterDefinition('Spoilers', [new Keyword('finale')], [Context::Feed], FilterAction::Hide, 3600))->id;
        $this->other = $this->blocks->addFilter('member-1', new FilterDefinition('Politics', [new Keyword('election', false)], [Context::Notifications]))->id;
    }

    private function privacy(): UserBlocksPrivacy
    {
        return new UserBlocksPrivacy($this->store, 'app_blocks_');
    }
}
