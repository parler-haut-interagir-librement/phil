<?php

declare(strict_types=1);

namespace Phil\UserBlocksBundle\Application;

use DateTimeImmutable;
use Override;
use Phil\UserBlocks\Contract\UserBlocksStoreInterface;
use Phil\UserBlocks\KeywordFilter;
use Phil\UserBlocks\Restriction;
use Phil\UserBlocks\Target;
use Phil\UserBlocksBundle\Application\Contract\InstanceBlocksStoreInterface;

/**
 * The members' store, as `UserBlocks` reads it once the measures of the instance count: each one reads as a measure
 * every member holds, unless they lifted it or hold their own on the same target, which wins.
 *
 * Only the two reads that judge content and notifications add them (`restrictionsOf()`, `restrictionsOn()`): `find()`,
 * the count and the writes stay the member's own, so lifting, replacing and the limit of measures ignore the instance.
 * The instance never measures a member, so `between()` is the members' alone.
 */
final readonly class InstanceAwareUserBlocksStore implements UserBlocksStoreInterface
{
    public function __construct(
        private UserBlocksStoreInterface $members,
        private InstanceBlocksStoreInterface $instance,
    ) {
    }

    #[Override]
    public function find(string $owner, Target $target): ?Restriction
    {
        return $this->members->find($owner, $target);
    }

    #[Override]
    public function save(Restriction $restriction): void
    {
        $this->members->save($restriction);
    }

    #[Override]
    public function remove(string $owner, Target $target): void
    {
        $this->members->remove($owner, $target);
    }

    #[Override]
    public function restrictionsOf(string $owner): array
    {
        $own = $this->members->restrictionsOf($owner);
        $blocks = $this->instance->all();

        if ([] === $blocks) {
            return $own;
        }

        return [...$own, ...$this->inherited($owner, $blocks, $own, $this->instance->liftedBy([$owner])[$owner] ?? [])];
    }

    #[Override]
    public function countRestrictionsOf(string $owner): int
    {
        return $this->members->countRestrictionsOf($owner);
    }

    #[Override]
    public function between(string $member, string $other): array
    {
        return $this->members->between($member, $other);
    }

    #[Override]
    public function restrictionsOn(array $targets, array $owners): array
    {
        $own = $this->members->restrictionsOn($targets, $owners);
        $keys = array_map(static fn (Target $target): string => $target->key(), $targets);
        $blocks = array_filter($this->instance->all(), static fn (InstanceBlock $block): bool => \in_array($block->target->key(), $keys, true));

        if ([] === $blocks) {
            return $own;
        }

        $ownBy = [];

        foreach ($own as $restriction) {
            $ownBy[$restriction->owner][] = $restriction;
        }

        $lifted = $this->instance->liftedBy($owners);
        $restrictions = $own;

        foreach ($owners as $owner) {
            array_push($restrictions, ...$this->inherited($owner, $blocks, $ownBy[$owner] ?? [], $lifted[$owner] ?? []));
        }

        return $restrictions;
    }

    #[Override]
    public function findFilter(string $owner, string $id): ?KeywordFilter
    {
        return $this->members->findFilter($owner, $id);
    }

    #[Override]
    public function saveFilter(KeywordFilter $filter): void
    {
        $this->members->saveFilter($filter);
    }

    #[Override]
    public function removeFilter(string $owner, string $id): void
    {
        $this->members->removeFilter($owner, $id);
    }

    #[Override]
    public function filtersOf(string $owner): array
    {
        return $this->members->filtersOf($owner);
    }

    #[Override]
    public function filtersFor(array $owners): array
    {
        return $this->members->filtersFor($owners);
    }

    #[Override]
    public function forget(string $member): void
    {
        $this->members->forget($member);
        $this->instance->forget($member);
    }

    #[Override]
    public function purgeExpired(DateTimeImmutable $now): int
    {
        return $this->members->purgeExpired($now);
    }

    /**
     * The measures of the instance the owner is bound by, read as their own.
     *
     * @param array<InstanceBlock> $blocks
     * @param list<Restriction>    $own    the owner's own measures, which win on the same target
     * @param list<string>         $lifted the keys of the targets the owner lifted
     *
     * @return list<Restriction>
     */
    private function inherited(string $owner, array $blocks, array $own, array $lifted): array
    {
        $taken = array_map(static fn (Restriction $restriction): string => $restriction->target->key(), $own);
        $inherited = [];

        foreach ($blocks as $block) {
            $key = $block->target->key();

            if (!\in_array($key, $taken, true) && !\in_array($key, $lifted, true)) {
                $inherited[] = new Restriction($owner, $block->target, $block->level, $block->since);
            }
        }

        return $inherited;
    }
}
