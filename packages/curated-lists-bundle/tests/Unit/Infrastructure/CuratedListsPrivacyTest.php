<?php

declare(strict_types=1);

namespace Phil\CuratedListsBundle\Tests\Unit\Infrastructure;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Override;
use Phil\CuratedLists\Access;
use Phil\CuratedLists\AnyMemberPolicy;
use Phil\CuratedLists\CuratedLists;
use Phil\CuratedLists\Dbal\DbalCuratedListsStore;
use Phil\CuratedLists\Entry;
use Phil\CuratedLists\ItemRef;
use Phil\CuratedLists\ListDefinition;
use Phil\CuratedListsBundle\Infrastructure\Privacy\CuratedListsPrivacy;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(CuratedListsPrivacy::class)]
final class CuratedListsPrivacyTest extends TestCase
{
    private Connection $connection;

    private CuratedLists $lists;

    #[Override]
    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $store = new DbalCuratedListsStore($this->connection, 'club_list');

        foreach ($store->configureSchema($this->connection->createSchemaManager()->introspectSchema())->toSql($this->connection->getDatabasePlatform()) as $sql) {
            $this->connection->executeStatement($sql);
        }

        $this->lists = new CuratedLists($store, new MockClock('2026-12-10 09:30:00 UTC'), policy: new AnyMemberPolicy());
    }

    public function testTheModule(): void
    {
        self::assertSame('curated_lists', $this->privacy()->module()->value);
        self::assertSame(CuratedListsPrivacy::MODULE, $this->privacy()->module()->value);
    }

    public function testTheExportGivesTheMembersListsAndTheirContributionsToOthers(): void
    {
        $own = $this->lists->create('member-1', new ListDefinition('Own'));
        $this->lists->add('member-1', $own->id, new ItemRef('game', 'g-1'), 'Mine');
        $open = $this->lists->create('member-2', new ListDefinition('Open', '', Access::Open));
        $this->lists->add('member-1', $open->id, new ItemRef('game', 'g-2'));

        $export = $this->privacy()->export(DataSubject::fromString('member-1'));

        self::assertSame(['lists', 'contributions'], array_keys($export));
        self::assertSame($this->lists->exportOf('member-1'), $export);
    }

    public function testTheExportNamesTheListsTheMemberCuratesWithTheirOwner(): void
    {
        $shared = $this->lists->create('member-2', new ListDefinition('Not theirs to tell'));
        $this->lists->inviteCollaborator('member-2', $shared->id, 'member-1');
        $this->lists->acceptInvitation('member-1', $shared->id);
        $this->lists->add('member-2', $shared->id, new ItemRef('game', 'g-1'), 'Private');

        self::assertSame(['collaborations' => [$shared->id]], $this->privacy()->export(DataSubject::fromString('member-1')));

        $this->privacy()->erase(DataSubject::fromString('member-1'));
        self::assertSame([], $this->privacy()->export(DataSubject::fromString('member-1')));
        self::assertSame([], $this->lists->get('member-2', $shared->id)->collaborators);
    }

    public function testAnInvitationIsExportedAndErased(): void
    {
        $list = $this->lists->create('member-2', new ListDefinition('Theirs'));
        $this->lists->inviteCollaborator('member-2', $list->id, 'member-1');

        self::assertSame(['invitations' => [$list->id]], $this->privacy()->export(DataSubject::fromString('member-1')));

        $this->privacy()->erase(DataSubject::fromString('member-1'));
        self::assertSame([], $this->privacy()->export(DataSubject::fromString('member-1')));
        self::assertSame([], $this->lists->get('member-2', $list->id)->invited);
    }

    public function testANoteSomeoneElseWroteIsNotTheirs(): void
    {
        $open = $this->lists->create('member-2', new ListDefinition('Open', '', Access::Open));
        $theirs = $this->lists->add('member-1', $open->id, new ItemRef('game', 'g-1'), 'Mine');
        $hers = $this->lists->add('member-2', $open->id, new ItemRef('game', 'g-2'), 'Hers');
        $this->lists->inviteCollaborator('member-2', $open->id, 'member-1');
        $this->lists->acceptInvitation('member-1', $open->id);
        $this->lists->annotate('member-1', $open->id, $hers->id, 'By member-1');
        $this->lists->annotate('member-2', $open->id, $theirs->id, 'By member-2');

        self::assertStringNotContainsString('By member-2', json_encode($this->privacy()->export(DataSubject::fromString('member-1')), \JSON_THROW_ON_ERROR));

        $this->privacy()->erase(DataSubject::fromString('member-1'));
        self::assertSame([['g-2', '']], array_map(static fn (Entry $entry): array => [$entry->item->id, $entry->note], $this->lists->entries('member-2', $open->id)));
    }

    public function testAnEmptyPartIsLeftOut(): void
    {
        $this->lists->create('member-1', new ListDefinition('Own'));

        self::assertSame(['lists' => $this->lists->exportOf('member-1')['lists']], $this->privacy()->export(DataSubject::fromString('member-1')));
        self::assertSame([], $this->privacy()->export(DataSubject::fromString('member-3')));
    }

    public function testTheExportOfAnIdentifierNoMemberCanHaveIsEmpty(): void
    {
        self::assertSame([], $this->privacy()->export(DataSubject::fromString('someone@example.com')));
    }

    public function testTheErasureDeletesTheMembersListsAndEveryEntryTheyAdded(): void
    {
        $this->lists->create('member-1', new ListDefinition('Own'));
        $open = $this->lists->create('member-2', new ListDefinition('Open', '', Access::Open));
        $this->lists->add('member-1', $open->id, new ItemRef('game', 'g-2'));
        $this->lists->add('member-2', $open->id, new ItemRef('game', 'g-3'));

        $report = $this->privacy()->erase(DataSubject::fromString('member-1'));
        $again = $this->privacy()->erase(DataSubject::fromString('member-1'));

        self::assertSame('curated_lists', $report->module->value);
        self::assertEquals(['club_list' => ErasureEffect::Deleted, 'club_list_collaborator' => ErasureEffect::Deleted, 'club_list_entry' => ErasureEffect::Deleted, 'club_list_owner' => ErasureEffect::Deleted], $report->effects);
        self::assertEquals($report, $again);
        self::assertSame([], $this->lists->listsOf('member-1'));
        self::assertSame(['g-3'], array_map(static fn (Entry $entry): string => $entry->item->id, $this->lists->entries('member-2', $open->id)));
        self::assertEquals(1, $this->connection->fetchOne('SELECT COUNT(*) FROM club_list'));
    }

    public function testTheErasureOfAnIdentifierNoMemberCanHaveReportsTheTables(): void
    {
        $report = $this->privacy()->erase(DataSubject::fromString('someone@example.com'));

        self::assertSame(['club_list', 'club_list_collaborator', 'club_list_entry', 'club_list_owner'], array_keys($report->effects));
    }

    public function testTheDefaultTable(): void
    {
        self::assertSame(['phil_curated_list', 'phil_curated_list_collaborator', 'phil_curated_list_entry', 'phil_curated_list_owner'], array_keys(new CuratedListsPrivacy($this->lists)->erase(DataSubject::fromString('member-9'))->effects));
    }

    private function privacy(): CuratedListsPrivacy
    {
        return new CuratedListsPrivacy($this->lists, 'club_list');
    }
}
