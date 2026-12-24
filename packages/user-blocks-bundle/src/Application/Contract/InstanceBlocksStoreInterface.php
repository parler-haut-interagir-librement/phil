<?php

declare(strict_types=1);

namespace Phil\UserBlocksBundle\Application\Contract;

use Phil\UserBlocks\Target;
use Phil\UserBlocksBundle\Application\InstanceBlock;

/**
 * Where the measures of the instance are kept, with the members who lifted one for themselves.
 */
interface InstanceBlocksStoreInterface
{
    /**
     * Keeps the measure, replacing the one on the same target, whose lifts stay.
     */
    public function save(InstanceBlock $block): void;

    /**
     * Removes the measure on the target and every lift of it.
     */
    public function remove(Target $target): void;

    /**
     * Every measure of the instance, in the order they were first taken.
     *
     * @return list<InstanceBlock>
     */
    public function all(): array;

    public function lift(string $member, Target $target): void;

    public function restore(string $member, Target $target): void;

    /**
     * The keys of the targets each of these members lifted for themselves, by member; a member who lifted none is left
     * out.
     *
     * @param list<string> $members
     *
     * @return array<string, list<string>>
     */
    public function liftedBy(array $members): array;

    /**
     * Forgets every lift of the member, when their account is erased.
     */
    public function forget(string $member): void;
}
