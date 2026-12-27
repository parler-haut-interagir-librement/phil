<?php

declare(strict_types=1);

namespace Phil\OrganizationsBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Doctrine\DBAL\DriverManager;
use Phil\OrganizationsBundle\Application\Contract\OrganizationStore;
use Phil\OrganizationsBundle\Application\Contract\UnitStore;
use Phil\OrganizationsBundle\Application\MemberErasure;
use Phil\OrganizationsBundle\Application\UnitOfWork;
use Phil\OrganizationsBundle\Domain\Model\Membership;
use Phil\OrganizationsBundle\Domain\Model\Removal;
use Phil\OrganizationsBundle\Domain\Model\TeamMembership;
use Phil\OrganizationsBundle\Domain\Model\UnitMembership;
use Phil\OrganizationsBundle\Domain\Status\JoinMethod;
use Phil\OrganizationsBundle\Domain\ValueObject\MemberId;
use Phil\OrganizationsBundle\Domain\ValueObject\OrganizationId;
use Phil\OrganizationsBundle\Domain\ValueObject\Roles;
use Phil\OrganizationsBundle\Domain\ValueObject\TeamId;
use Phil\OrganizationsBundle\Domain\ValueObject\UnitId;
use Phil\OrganizationsBundle\Infrastructure\Dbal\DbalOrganizationStore;
use Phil\OrganizationsBundle\Infrastructure\Dbal\OrganizationTables;
use Phil\OrganizationsBundle\Infrastructure\Privacy\OrganizationsPrivacy;
use Phil\OrganizationsBundle\Tests\Fixtures\Stage;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Infrastructure\Testing\AssertsRawErasure;
use Phil\PrivacyBundle\Infrastructure\Testing\PersonalColumns;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(OrganizationsPrivacy::class)]
final class PrivacyTest extends TestCase
{
    use AssertsRawErasure;

    public function testExportAndErase(): void
    {
        $stage = new Stage();
        $acme = $stage->acme();
        $team = $stage->teams->create($acme->id, Stage::member('ann'), 'Design');
        $stage->teams->addMember($team->id, Stage::member('ann'), Stage::member('bob'), ['maintainer']);
        $issued = $stage->invitations->create($acme->id, Stage::member('bob'), ['member'], null, 3);
        $sales = $stage->units->create($acme->id, Stage::member('ann'), 'Sales');
        $stage->units->addMember($sales->id, Stage::member('ann'), Stage::member('bob'), ['manager']);
        $privacy = new OrganizationsPrivacy($stage->store, $stage->erasure, $stage->unitStore);
        $at = $stage->clock->now()->format(\DATE_ATOM);

        self::assertSame('organizations', $privacy->module()->value);
        self::assertSame([
            'memberships' => [['organization' => $acme->id->value, 'name' => 'Acme Guild', 'roles' => ['admin'], 'joined_by' => 'added', 'joined_at' => $at]],
            'teams' => [['team' => $team->id->value, 'name' => 'Design', 'roles' => ['maintainer'], 'joined_at' => $at]],
            'units' => [['organization' => $acme->id->value, 'unit' => $sales->id->value, 'name' => 'Sales', 'roles' => ['manager'], 'joined_at' => $at]],
            'invitations_created' => [['organization' => $acme->id->value, 'roles' => ['member'], 'max_uses' => 3, 'uses' => 0, 'created_at' => $at, 'expires_at' => $issued->invitation->expiresAt->format(\DATE_ATOM), 'revoked_at' => null]],
        ], $privacy->export(DataSubject::fromString('bob')));
        self::assertSame(['memberships'], array_keys($privacy->export(DataSubject::fromString('cam'))));
        self::assertSame([], $privacy->export(DataSubject::fromString('zed')));
        self::assertSame([], $privacy->export(DataSubject::fromString('bob@example.org')));

        $report = $privacy->erase(DataSubject::fromString('bob'));

        self::assertSame('organizations', $report->module->value);
        self::assertSame([
            'phil_organization_member' => ErasureEffect::Deleted,
            'phil_organization_member_role' => ErasureEffect::Deleted,
            'phil_organization_removal' => ErasureEffect::Deleted,
            'phil_organization_team_member' => ErasureEffect::Deleted,
            'phil_organization_unit_member' => ErasureEffect::Deleted,
            'phil_organization_invitation' => ErasureEffect::Pseudonymised,
        ], $report->effects);
        self::assertSame([], $privacy->export(DataSubject::fromString('bob')));
        self::assertNull($stage->unitStore->unitMembership($sales->id, Stage::member('bob')));
        self::assertNull($stage->store->invitation($issued->invitation->id)?->createdBy);
        self::assertEquals($report, $privacy->erase(DataSubject::fromString('bob')));
        self::assertEquals($report, $privacy->erase(DataSubject::fromString('bob@example.org')));
        self::assertNotNull($stage->members->membership($acme->id, Stage::member('cam')));
    }

    public function testTheExportListsTheRemovals(): void
    {
        $stage = new Stage();
        $acme = $stage->acme();
        $stage->members->remove($acme->id, Stage::member('ann'), Stage::member('cam'));
        $at = $stage->clock->now()->format(\DATE_ATOM);

        self::assertSame(['removals' => [['organization' => $acme->id->value, 'name' => 'Acme Guild', 'removed_at' => $at]]], new OrganizationsPrivacy($stage->store, $stage->erasure)->export(DataSubject::fromString('cam')));
    }

    public function testARemovalWhoseOrganizationIsGoneIsExportedWithoutAName(): void
    {
        $stage = new Stage();
        $stage->store->saveRemoval(Removal::of(OrganizationId::fromString('gone'), Stage::member('cam'), $stage->clock->now()));

        self::assertSame(['removals' => [['organization' => 'gone', 'name' => null, 'removed_at' => $stage->clock->now()->format(\DATE_ATOM)]]], new OrganizationsPrivacy($stage->store, $stage->erasure)->export(DataSubject::fromString('cam')));
    }

    public function testTheExportTellsInvitationsApart(): void
    {
        $stage = new Stage();
        $acme = $stage->acme();
        $revoked = $stage->invitations->create($acme->id, Stage::member('ann'), ['member'], null, 2);
        $stage->invitations->revoke($acme->id, $revoked->invitation->id, Stage::member('ann'));
        $stage->invitations->create($acme->id, Stage::member('ann'), ['member'], null, 5);

        $export = new OrganizationsPrivacy($stage->store, $stage->erasure)->export(DataSubject::fromString('ann'))['invitations_created'] ?? [];
        self::assertIsArray($export);

        self::assertEqualsCanonicalizing([[2, $stage->clock->now()->format(\DATE_ATOM)], [5, null]], array_map(static fn (mixed $row): array => \is_array($row) ? [$row['max_uses'], $row['revoked_at']] : [], $export));
    }

    /**
     * On SQLite, read in the raw rows: no membership, role or invitation names the member after the erasure.
     */
    public function testTheErasureLeavesNothingOfTheMemberInTheRawRows(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $store = new DbalOrganizationStore($connection);
        $manager = $connection->createSchemaManager();
        $manager->migrateSchema($store->configureSchema($manager->introspectSchema()));

        $stage = new Stage($store);
        $acme = $stage->acme();
        $team = $stage->teams->create($acme->id, Stage::member('ann'), 'Design');
        $stage->teams->addMember($team->id, Stage::member('ann'), Stage::member('bob'), ['maintainer']);
        $stage->invitations->create($acme->id, Stage::member('bob'), ['member'], null, 3);

        $sales = $stage->units->create($acme->id, Stage::member('ann'), 'Sales');
        $stage->units->addMember($sales->id, Stage::member('ann'), Stage::member('bob'), ['manager']);
        $other = $stage->organizations->create('Other', Stage::member('ann'));
        $stage->members->add($other->id, Stage::member('ann'), Stage::member('bob'), ['member']);
        $stage->members->remove($other->id, Stage::member('ann'), Stage::member('bob'));

        $member = ['member_id' => 'bob'];

        self::assertErasureLeavesNoPersonalValue(
            $connection,
            new OrganizationsPrivacy($stage->store, $stage->erasure, $stage->unitStore),
            DataSubject::fromString('bob'),
            PersonalColumns::named(OrganizationTables::MEMBER, OrganizationTables::MEMBER, ['member_id'], $member),
            PersonalColumns::named(OrganizationTables::MEMBER_ROLE, OrganizationTables::MEMBER_ROLE, ['member_id'], $member),
            PersonalColumns::named(OrganizationTables::REMOVAL, OrganizationTables::REMOVAL, ['member_id'], $member),
            PersonalColumns::named(OrganizationTables::TEAM_MEMBER, OrganizationTables::TEAM_MEMBER, ['member_id'], $member),
            PersonalColumns::named(OrganizationTables::UNIT_MEMBER, OrganizationTables::UNIT_MEMBER, ['member_id'], $member),
            PersonalColumns::named(OrganizationTables::INVITATION, OrganizationTables::INVITATION, ['created_by'], ['created_by' => 'bob']),
        );
        self::assertNotSame([], $connection->fetchFirstColumn('SELECT member_id FROM '.OrganizationTables::MEMBER), 'the other members stay');
    }

    public function testAMembershipWhoseOrganizationOrTeamIsGoneIsExportedWithoutAName(): void
    {
        $joined = new DateTimeImmutable('@1000');
        $store = self::createStub(OrganizationStore::class);
        $store->method('membershipsOf')->willReturn([Membership::restored(OrganizationId::fromString('o1'), MemberId::fromString('bob'), Roles::of(['member']), JoinMethod::Added, $joined)]);
        $store->method('teamMembershipsOf')->willReturn([TeamMembership::restored(TeamId::fromString('t1'), MemberId::fromString('bob'), Roles::of(['member']), $joined)]);
        $privacy = new OrganizationsPrivacy($store, new MemberErasure($store, new UnitOfWork($store), new MockClock()));

        $export = $privacy->export(DataSubject::fromString('bob'));

        self::assertSame([
            'memberships' => [['organization' => 'o1', 'name' => null, 'roles' => ['member'], 'joined_by' => 'added', 'joined_at' => '1970-01-01T00:16:40+00:00']],
            'teams' => [['team' => 't1', 'name' => null, 'roles' => ['member'], 'joined_at' => '1970-01-01T00:16:40+00:00']],
        ], $export);

        $units = self::createStub(UnitStore::class);
        $units->method('unitMembershipsOf')->willReturn([UnitMembership::restored(UnitId::fromString('u1'), OrganizationId::fromString('o1'), MemberId::fromString('bob'), Roles::of(['member']), $joined)]);
        $withUnits = new OrganizationsPrivacy($store, new MemberErasure($store, new UnitOfWork($store), new MockClock()), $units);

        self::assertSame([['organization' => 'o1', 'unit' => 'u1', 'name' => null, 'roles' => ['member'], 'joined_at' => '1970-01-01T00:16:40+00:00']], $withUnits->export(DataSubject::fromString('bob'))['units'] ?? null);
    }
}
