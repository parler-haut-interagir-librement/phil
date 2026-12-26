<?php

declare(strict_types=1);

namespace Phil\OrganizationsBundle\Infrastructure\Access;

use Override;
use Phil\AccessBundle\Application\Contract\SubjectErasure;
use Phil\OrganizationsBundle\Application\Contract\AccessPublisher;
use Phil\OrganizationsBundle\Domain\Event\MemberJoined;
use Phil\OrganizationsBundle\Domain\Event\MemberLeft;
use Phil\OrganizationsBundle\Domain\Event\MemberRolesChanged;
use Phil\OrganizationsBundle\Domain\Event\TeamCreated;
use Phil\OrganizationsBundle\Domain\Event\TeamDeleted;
use Phil\OrganizationsBundle\Domain\Event\TeamMemberAdded;
use Phil\OrganizationsBundle\Domain\Event\TeamMemberRemoved;
use Phil\OrganizationsBundle\Domain\Event\TeamMemberRolesChanged;
use Phil\OrganizationsBundle\Domain\Event\UnitCreated;
use Phil\OrganizationsBundle\Domain\Event\UnitMemberAdded;
use Phil\OrganizationsBundle\Domain\Event\UnitMemberRemoved;
use Phil\OrganizationsBundle\Domain\Event\UnitMemberRolesChanged;
use Phil\OrganizationsBundle\Domain\Event\UnitMoved;
use Phil\OrganizationsBundle\Domain\ValueObject\MemberId;
use Phil\Resource\ResourceReference;
use Phil\ResourcePermissions\Contract\TupleStore;
use Phil\ResourcePermissions\RelationTuple;
use Phil\ResourcePermissions\RelationWriter;
use Phil\ResourcePermissions\Subject;

/**
 * Publishes memberships and roles as tuples of `phil/resource-permissions`, before each change is committed: a role held
 * is a tuple `organization:<id>#<role>@member:<id>`, a team role `team:<id>#<role>@member:<id>`, a team's organization
 * `team:<id>#organization@organization:<id>`; with the units in the access model, a unit role
 * `unit:<id>#<role>@member:<id>`, a unit's organization `unit:<id>#organization@organization:<id>` and its parent
 * `unit:<id>#parent@unit:<id>`, rewritten when the unit moves.
 *
 * The tuples are written through the store of `phil/access-bundle`, in the partition of its scope: with the tuples
 * partitioned by tenant, they go to the active tenant, and a change made outside any tenant fails, rolled back. On the
 * same connection as the organizations, the change and its tuples are committed together. An erasure needs no tenant:
 * it takes the member's tuples away in every partition.
 */
final readonly class MembershipTuples implements AccessPublisher
{
    public function __construct(
        private RelationWriter $writer,
        private TupleStore $store,
        private OrganizationRelations $relations,
        private ?SubjectErasure $erasure = null,
    ) {
    }

    #[Override]
    public function publish(array $events): void
    {
        foreach ($events as $event) {
            match ($event::class) {
                MemberJoined::class => $this->onMemberJoined($event),
                MemberRolesChanged::class => $this->onMemberRolesChanged($event),
                MemberLeft::class => $this->onMemberLeft($event),
                TeamCreated::class => $this->onTeamCreated($event),
                TeamDeleted::class => $this->onTeamDeleted($event),
                TeamMemberAdded::class => $this->onTeamMemberAdded($event),
                TeamMemberRolesChanged::class => $this->onTeamMemberRolesChanged($event),
                TeamMemberRemoved::class => $this->onTeamMemberRemoved($event),
                UnitCreated::class => $this->onUnitCreated($event),
                UnitMoved::class => $this->onUnitMoved($event),
                UnitMemberAdded::class => $this->onUnitMemberAdded($event),
                UnitMemberRolesChanged::class => $this->onUnitMemberRolesChanged($event),
                UnitMemberRemoved::class => $this->onUnitMemberRemoved($event),
                default => null,
            };
        }
    }

    #[Override]
    public function erase(MemberId $member, array $events): void
    {
        if ($this->erasure instanceof SubjectErasure) {
            $this->erasure->forget(ResourceReference::of(OrganizationRelations::MEMBER_KIND, $member->value), $this->relations->kinds());

            return;
        }

        $this->publish($events);
    }

    private function onMemberJoined(MemberJoined $event): void
    {
        $this->update([], $this->tuples($this->organization($event->organizationId), $event->memberId, $event->roles));
    }

    private function onMemberRolesChanged(MemberRolesChanged $event): void
    {
        $organization = $this->organization($event->organizationId);
        $this->update(
            $this->tuples($organization, $event->memberId, array_values(array_diff($event->previousRoles, $event->roles))),
            $this->tuples($organization, $event->memberId, array_values(array_diff($event->roles, $event->previousRoles))),
        );
    }

    private function onMemberLeft(MemberLeft $event): void
    {
        $this->update($this->tuples($this->organization($event->organizationId), $event->memberId, $event->roles), []);
    }

    private function onTeamCreated(TeamCreated $event): void
    {
        $this->writer->grant($this->team($event->teamId), OrganizationRelations::ORGANIZATION_RELATION, $this->organization($event->organizationId));
    }

    private function onTeamDeleted(TeamDeleted $event): void
    {
        $this->writer->forget($this->team($event->teamId));
    }

    private function onTeamMemberAdded(TeamMemberAdded $event): void
    {
        $this->update([], $this->tuples($this->team($event->teamId), $event->memberId, $event->roles));
    }

    private function onTeamMemberRolesChanged(TeamMemberRolesChanged $event): void
    {
        $team = $this->team($event->teamId);
        $this->update(
            $this->tuples($team, $event->memberId, array_values(array_diff($event->previousRoles, $event->roles))),
            $this->tuples($team, $event->memberId, array_values(array_diff($event->roles, $event->previousRoles))),
        );
    }

    private function onTeamMemberRemoved(TeamMemberRemoved $event): void
    {
        $this->update($this->tuples($this->team($event->teamId), $event->memberId, $event->roles), []);
    }

    private function onUnitCreated(UnitCreated $event): void
    {
        $unit = $this->unit($event->unitId);

        if (!$unit instanceof ResourceReference) {
            return;
        }

        $grant = [new RelationTuple($unit, OrganizationRelations::ORGANIZATION_RELATION, Subject::of($this->organization($event->organizationId)))];

        if (null !== $event->parentId) {
            $grant[] = $this->parentTuple($unit, $event->parentId);
        }

        $this->update([], $grant);
    }

    private function onUnitMoved(UnitMoved $event): void
    {
        $unit = $this->unit($event->unitId);

        if (!$unit instanceof ResourceReference) {
            return;
        }

        $this->update(
            null === $event->previousParentId ? [] : [$this->parentTuple($unit, $event->previousParentId)],
            null === $event->parentId ? [] : [$this->parentTuple($unit, $event->parentId)],
        );
    }

    private function onUnitMemberAdded(UnitMemberAdded $event): void
    {
        $unit = $this->unit($event->unitId);

        if ($unit instanceof ResourceReference) {
            $this->update([], $this->tuples($unit, $event->memberId, $event->roles));
        }
    }

    private function onUnitMemberRolesChanged(UnitMemberRolesChanged $event): void
    {
        $unit = $this->unit($event->unitId);

        if ($unit instanceof ResourceReference) {
            $this->update(
                $this->tuples($unit, $event->memberId, array_values(array_diff($event->previousRoles, $event->roles))),
                $this->tuples($unit, $event->memberId, array_values(array_diff($event->roles, $event->previousRoles))),
            );
        }
    }

    private function onUnitMemberRemoved(UnitMemberRemoved $event): void
    {
        $unit = $this->unit($event->unitId);

        if ($unit instanceof ResourceReference) {
            $this->update($this->tuples($unit, $event->memberId, $event->roles), []);
        }
    }

    /**
     * The tuples to delete go to the store without the writer, which refuses a relation the model does not declare: the
     * role of a member may have left the configuration since they were given it.
     *
     * @param list<RelationTuple> $delete
     * @param list<RelationTuple> $write
     */
    private function update(array $delete, array $write): void
    {
        if ([] !== $delete) {
            $this->store->update($delete, []);
        }

        if ([] !== $write) {
            $this->writer->update([], $write);
        }
    }

    /**
     * @param list<string> $roles
     *
     * @return list<RelationTuple>
     */
    private function tuples(ResourceReference $object, string $memberId, array $roles): array
    {
        $member = Subject::of(ResourceReference::of(OrganizationRelations::MEMBER_KIND, $memberId));

        return array_map(static fn (string $role): RelationTuple => new RelationTuple($object, $role, $member), $roles);
    }

    private function organization(string $id): ResourceReference
    {
        return ResourceReference::of($this->relations->organizationKind, $id);
    }

    private function team(string $id): ResourceReference
    {
        return ResourceReference::of($this->relations->teamKind, $id);
    }

    /**
     * The unit in the access model, or null when the units are left out of it.
     */
    private function unit(string $id): ?ResourceReference
    {
        return null === $this->relations->unitKind ? null : ResourceReference::of($this->relations->unitKind, $id);
    }

    private function parentTuple(ResourceReference $unit, string $parentId): RelationTuple
    {
        return new RelationTuple($unit, OrganizationRelations::PARENT_RELATION, Subject::of(ResourceReference::of($unit->key, $parentId)));
    }
}
