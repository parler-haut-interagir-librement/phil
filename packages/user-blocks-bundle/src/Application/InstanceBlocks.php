<?php

declare(strict_types=1);

namespace Phil\UserBlocksBundle\Application;

use Phil\UserBlocks\Identifier;
use Phil\UserBlocks\RestrictionLevel;
use Phil\UserBlocks\Target;
use Phil\UserBlocksBundle\Application\Contract\InstanceBlocksStoreInterface;
use Phil\UserBlocksBundle\Application\Exception\InstanceBlockRefused;
use Psr\Clock\ClockInterface;

/**
 * The measures the instance takes for every member, each one a member may lift for themselves (Mbin, Lemmy): the
 * administrators mute or ignore a group or a domain, and `UserBlocks` treats it as a measure each member holds, unless
 * they lifted it or hold their own on the same target.
 */
final readonly class InstanceBlocks
{
    /** The most measures the instance holds: every check of a page reads them all. */
    public const int MAX_BLOCKS = 1000;

    public function __construct(
        private InstanceBlocksStoreInterface $store,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Takes the measure for every member, or changes its level; the members who lifted it keep it lifted.
     */
    public function take(Target $target, RestrictionLevel $level): InstanceBlock
    {
        $existing = $this->on($target);

        if (!$existing instanceof InstanceBlock && \count($this->store->all()) >= self::MAX_BLOCKS) {
            throw InstanceBlockRefused::because(\sprintf('The instance holds %d measures at most.', self::MAX_BLOCKS));
        }

        $block = new InstanceBlock($target, $level, $existing->since ?? $this->clock->now());
        $this->store->save($block);

        return $block;
    }

    /**
     * Removes the measure for everyone, and says whether there was one.
     */
    public function remove(Target $target): bool
    {
        if (!$this->on($target) instanceof InstanceBlock) {
            return false;
        }

        $this->store->remove($target);

        return true;
    }

    /**
     * @return list<InstanceBlock>
     */
    public function all(): array
    {
        return $this->store->all();
    }

    public function on(Target $target): ?InstanceBlock
    {
        return array_find($this->store->all(), static fn (InstanceBlock $block): bool => $block->target->equals($target));
    }

    /**
     * The member stops being bound by the measure, and the method says whether the instance holds one on the target.
     */
    public function liftFor(string $member, Target $target): bool
    {
        if (!$this->on($target) instanceof InstanceBlock) {
            return false;
        }

        $this->store->lift(Identifier::member($member), $target);

        return true;
    }

    /**
     * The member is bound by the measure again.
     */
    public function restoreFor(string $member, Target $target): void
    {
        $this->store->restore(Identifier::member($member), $target);
    }

    /**
     * Whether the member lifted the measure on the target for themselves.
     */
    public function isLiftedBy(string $member, Target $target): bool
    {
        $member = Identifier::member($member);

        return \in_array($target->key(), $this->store->liftedBy([$member])[$member] ?? [], true);
    }
}
