<?php

declare(strict_types=1);

namespace Phil\OrganizationsBundle\Infrastructure\Access;

use Phil\OrganizationsBundle\Application\Contract\OrganizationStore;
use Phil\OrganizationsBundle\Application\Contract\UnitStore;
use Phil\OrganizationsBundle\Application\Exception\UnknownOrganization;
use Phil\OrganizationsBundle\Application\RoleCatalog;
use Phil\OrganizationsBundle\Domain\Model\Organization;
use Phil\OrganizationsBundle\Domain\Model\Unit;
use Phil\OrganizationsBundle\Domain\ValueObject\MemberId;
use Phil\OrganizationsBundle\Domain\ValueObject\OrganizationId;
use Phil\OrganizationsBundle\Domain\ValueObject\Roles;
use Phil\OrganizationsBundle\Domain\ValueObject\UnitId;
use Phil\Resource\ResourceReference;
use Phil\ResourcePermissions\Contract\TupleStore;
use Phil\ResourcePermissions\RelationTuple;
use Phil\ResourcePermissions\RelationWriter;
use Phil\ResourcePermissions\Subject;

/**
 * Brings the tuples of one organization, its teams and its units back to what their memberships say, under the lock of
 * the organization: the missing ones are written, those nothing explains any more are deleted. It reads and writes the
 * partition of the scope of `phil/access-bundle`, the active tenant when the tuples are partitioned by tenant.
 *
 * A role that left the configuration is no relation of the model: its tuples grant nothing, and are found only while a
 * membership still names it.
 */
final readonly class AccessSync
{
    /** Every tuple of a relation, in one read. */
    private const int ALL = \PHP_INT_MAX;

    public function __construct(
        private OrganizationStore $store,
        private RelationWriter $writer,
        private TupleStore $tuples,
        private OrganizationRelations $relations,
        private ?UnitStore $units = null,
    ) {
    }

    /**
     * @return array{int, int} how many tuples were written, and how many deleted
     *
     * @throws UnknownOrganization when there is none
     */
    public function sync(OrganizationId $id): array
    {
        return $this->store->transactional(function () use ($id): array {
            if (!$this->store->organization($id, true) instanceof Organization) {
                throw UnknownOrganization::named($id->value);
            }

            $organization = ResourceReference::of($this->relations->organizationKind, $id->value);
            $changes = [
                $this->compare($organization, $this->relations->roles, $this->membersOf($id), []),
                ...$this->teams($id, $organization),
                ...$this->unitsOf($id, $organization),
            ];

            return [array_sum(array_column($changes, 0)), array_sum(array_column($changes, 1))];
        });
    }

    /**
     * @return list<array{int, int}>
     */
    private function teams(OrganizationId $id, ResourceReference $organization): array
    {
        $changes = [];
        $kept = [];

        foreach ($this->store->teams($id) as $team) {
            $kept[] = $team->id->value;
            $changes[] = $this->compare(
                ResourceReference::of($this->relations->teamKind, $team->id->value),
                $this->relations->teamRoles,
                $this->store->teamMemberships($team->id),
                [OrganizationRelations::ORGANIZATION_RELATION => $organization],
            );
        }

        foreach ($this->tuples->objects($this->relations->teamKind, OrganizationRelations::ORGANIZATION_RELATION, Subject::of($organization), self::ALL) as $tuple) {
            if (!\in_array($tuple->object->id, $kept, true)) {
                $changes[] = [0, $this->tuples->forget($tuple->object)];
            }
        }

        return $changes;
    }

    /**
     * @return list<array{int, int}>
     */
    private function unitsOf(OrganizationId $id, ResourceReference $organization): array
    {
        $kind = $this->relations->unitKind;
        $store = $this->units;

        if (null === $kind || !$store instanceof UnitStore) {
            return [];
        }

        return array_map(function (Unit $unit) use ($store, $kind, $organization): array {
            $parentId = $unit->parentId();

            return $this->compare(ResourceReference::of($kind, $unit->id->value), $this->relations->unitRoles, $this->unitMembersOf($store, $unit->id), [
                OrganizationRelations::ORGANIZATION_RELATION => $organization,
                OrganizationRelations::PARENT_RELATION => $parentId instanceof UnitId ? ResourceReference::of($kind, $parentId->value) : null,
            ]);
        }, $store->units($id));
    }

    /**
     * @param iterable<object{memberId: MemberId, roles: Roles}> $memberships
     * @param array<string, ResourceReference|null>              $links       what the object is tied to, by relation
     *
     * @return array{int, int}
     */
    private function compare(ResourceReference $object, RoleCatalog $roles, iterable $memberships, array $links): array
    {
        $relations = [...$roles->names(), ...array_keys($links)];
        $missing = [];
        $delete = [];

        foreach (array_filter($links) as $relation => $reference) {
            $tuple = new RelationTuple($object, $relation, Subject::of($reference));
            $missing[$tuple->key()] = $tuple;
        }

        foreach ($memberships as $membership) {
            foreach ($membership->roles->names as $role) {
                $relations[] = $role;

                if ($roles->has($role)) {
                    $tuple = new RelationTuple($object, $role, Subject::of(ResourceReference::of(OrganizationRelations::MEMBER_KIND, $membership->memberId->value)));
                    $missing[$tuple->key()] = $tuple;
                }
            }
        }

        foreach (array_unique($relations) as $relation) {
            foreach ($this->tuples->subjects($object, $relation, self::ALL) as $tuple) {
                if (isset($missing[$tuple->key()]) && null === $tuple->expiresAt) {
                    unset($missing[$tuple->key()]);
                } else {
                    $delete[] = $tuple;
                }
            }
        }

        if ([] !== $delete) {
            $this->tuples->update($delete, []);
        }

        foreach (array_chunk($missing, RelationWriter::MAX_TUPLES) as $tuples) {
            $this->writer->update([], $tuples);
        }

        return [\count($missing), \count($delete)];
    }

    /**
     * @return iterable<object{memberId: MemberId, roles: Roles}>
     */
    private function membersOf(OrganizationId $id): iterable
    {
        $after = null;

        do {
            $page = $this->store->memberships($id, OrganizationStore::MAX_PAGE, $after);
            yield from $page;
            $after = array_last($page)?->memberId->value;
        } while (null !== $after);
    }

    /**
     * @return iterable<object{memberId: MemberId, roles: Roles}>
     */
    private function unitMembersOf(UnitStore $store, UnitId $id): iterable
    {
        $after = null;

        do {
            $page = $store->unitMemberships($id, OrganizationStore::MAX_PAGE, $after);
            yield from $page;
            $after = array_last($page)?->memberId->value;
        } while (null !== $after);
    }
}
