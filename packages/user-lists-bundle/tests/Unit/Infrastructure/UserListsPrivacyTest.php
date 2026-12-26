<?php

declare(strict_types=1);

namespace Phil\UserListsBundle\Tests\Unit\Infrastructure;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Override;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\UserLists\Dbal\DbalUserListsStore;
use Phil\UserLists\ListDefinition;
use Phil\UserLists\UserLists;
use Phil\UserLists\Visibility;
use Phil\UserListsBundle\Infrastructure\Doctrine\ListPresence;
use Phil\UserListsBundle\Infrastructure\Privacy\UserListsPrivacy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use UnexpectedValueException;

#[CoversClass(ListPresence::class)]
#[CoversClass(UserListsPrivacy::class)]
final class UserListsPrivacyTest extends TestCase
{
    private Connection $connection;

    private UserLists $lists;

    #[Override]
    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $store = new DbalUserListsStore($this->connection, 'club_list');

        foreach ($store->configureSchema($this->connection->createSchemaManager()->introspectSchema())->toSql($this->connection->getDatabasePlatform()) as $sql) {
            $this->connection->executeStatement($sql);
        }

        $this->lists = new UserLists($store, new MockClock('2026-12-10 09:30:00 UTC'));
    }

    public function testTheModule(): void
    {
        self::assertSame('user_lists', $this->privacy()->module()->value);
        self::assertSame(UserListsPrivacy::MODULE, $this->privacy()->module()->value);
    }

    public function testTheExportGivesTheListsTheMemberKeepsWithTheirMembers(): void
    {
        $players = $this->lists->create('member-1', new ListDefinition('Players', 'Thursday table', Visibility::Shared));
        $this->lists->addMany('member-1', $players->id, ['member-2', 'member-3']);
        $theirs = $this->lists->create('member-2', new ListDefinition('Theirs'));
        $this->lists->add('member-2', $theirs->id, 'member-1');

        self::assertSame(['lists' => [[
            'id' => $players->id,
            'created_at' => '2026-12-10T09:30:00+00:00',
            'updated_at' => '2026-12-10T09:30:00+00:00',
            'title' => 'Players',
            'description' => 'Thursday table',
            'visibility' => 'shared',
            'exclusive' => false,
            'replies_policy' => 'list',
            'members' => ['member-2', 'member-3'],
        ]]], $this->privacy()->export(DataSubject::fromString('member-1')));
    }

    public function testTheExportOfAMemberWithoutListsIsEmpty(): void
    {
        $theirs = $this->lists->create('member-2', new ListDefinition('Theirs'));
        $this->lists->add('member-2', $theirs->id, 'member-1');

        self::assertSame([], $this->privacy()->export(DataSubject::fromString('member-1')), 'Whose lists a member is on stays with their owners.');
    }

    public function testTheExportSaysOnHowManyListsOfOthersTheMemberIsAndNeverWhich(): void
    {
        $presence = new UserListsPrivacy($this->lists, 'club_list', new ListPresence($this->connection, 'club_list'));
        $private = $this->lists->create('member-2', new ListDefinition('Private'));
        $shared = $this->lists->create('member-3', new ListDefinition('Shared', visibility: Visibility::Shared));
        $this->lists->add('member-2', $private->id, 'member-1');

        $first = $presence->export(DataSubject::fromString('member-1'));
        self::assertSame(['on_lists_of_others' => 1], $first);

        $this->lists->add('member-3', $shared->id, 'member-1');
        $own = $this->lists->create('member-1', new ListDefinition('Own'));
        $this->lists->add('member-1', $own->id, 'member-3');
        $export = $presence->export(DataSubject::fromString('member-1'));

        self::assertSame(['lists', 'on_lists_of_others'], array_keys($export));
        self::assertSame(2, $export['on_lists_of_others']);
        self::assertSame([], array_filter(['Private', 'Shared', 'member-2', $private->id, $shared->id], static fn (string $told): bool => str_contains(json_encode($export, \JSON_THROW_ON_ERROR), $told)));
        self::assertSame(1, $presence->export(DataSubject::fromString('member-3'))['on_lists_of_others'] ?? null, 'Their own list is not one of others.');
        self::assertSame(['lists'], array_keys($presence->export(DataSubject::fromString('member-2'))), 'On no list of others, there is nothing to say.');
        self::assertSame([], $presence->export(DataSubject::fromString('member-4')));
    }

    public function testACountTheDriverGivesAsTextIsANumber(): void
    {
        $connection = self::createStub(Connection::class);
        $connection->method('fetchOne')->willReturn('12');

        self::assertSame(12, new ListPresence($connection, 'club_list')->countOf('member-1'));
    }

    public function testACountThatIsNoNumberIsRefused(): void
    {
        $connection = self::createStub(Connection::class);
        $connection->method('fetchOne')->willReturn(false);

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessageIsOrContains('A count of stored lists is not a number.');

        new ListPresence($connection, 'club_list')->countOf('member-1');
    }

    public function testTheExportOfAnIdentifierNoMemberCanHaveIsEmpty(): void
    {
        self::assertSame([], $this->privacy()->export(DataSubject::fromString('someone@example.com')));
    }

    public function testTheErasureDeletesTheMembersListsAndTheirPlaceOnOthersLists(): void
    {
        $own = $this->lists->create('member-1', new ListDefinition('Own'));
        $this->lists->add('member-1', $own->id, 'member-2');
        $theirs = $this->lists->create('member-2', new ListDefinition('Theirs'));
        $this->lists->addMany('member-2', $theirs->id, ['member-1', 'member-3']);

        $report = $this->privacy()->erase(DataSubject::fromString('member-1'));
        $again = $this->privacy()->erase(DataSubject::fromString('member-1'));

        self::assertSame('user_lists', $report->module->value);
        self::assertEquals(['club_list' => ErasureEffect::Deleted, 'club_list_member' => ErasureEffect::Deleted, 'club_list_owner' => ErasureEffect::Deleted], $report->effects);
        self::assertEquals($report, $again);
        self::assertSame([], $this->lists->listsOf('member-1'));
        self::assertSame(['member-3'], $this->lists->members('member-2', $theirs->id));
        self::assertEquals(1, $this->connection->fetchOne('SELECT COUNT(*) FROM club_list'));
    }

    public function testTheErasureOfAnIdentifierNoMemberCanHaveReportsTheTables(): void
    {
        $report = $this->privacy()->erase(DataSubject::fromString('someone@example.com'));

        self::assertSame('user_lists', $report->module->value);
        self::assertSame(['club_list', 'club_list_member', 'club_list_owner'], array_keys($report->effects));
    }

    public function testTheDefaultTable(): void
    {
        self::assertSame(['phil_user_list', 'phil_user_list_member', 'phil_user_list_owner'], array_keys(new UserListsPrivacy($this->lists)->erase(DataSubject::fromString('member-9'))->effects));
    }

    private function privacy(): UserListsPrivacy
    {
        return new UserListsPrivacy($this->lists, 'club_list');
    }
}
