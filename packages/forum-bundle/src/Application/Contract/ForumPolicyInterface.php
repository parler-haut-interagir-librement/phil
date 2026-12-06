<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Application\Contract;

use Phil\ForumBundle\Domain\Enum\ForumAction;

/**
 * Who reads, starts threads, replies and votes in a forum, and who moderates it. The application implements it from
 * its own roles, groups or trust levels, and names the service in `phil_forum.policy`.
 *
 * Each method receives the path of the forum: the keys from the top forum down to the forum itself, so that a forum
 * inherits what its parents allow and who moderates them.
 */
interface ForumPolicyInterface
{
    /**
     * Null to allow the member the action in the forum, or the reason shown when it is refused.
     *
     * @param non-empty-list<string> $path the forum keys, from the top down to the forum
     */
    public function refusal(ForumAction $action, string $member, array $path): ?string;

    /**
     * Whether the member moderates the forum: revises, hides and deletes any post, pins, closes, archives, moves,
     * merges and splits threads, and posts without the slow mode.
     *
     * @param non-empty-list<string> $path the forum keys, from the top down to the forum
     */
    public function moderates(string $member, array $path): bool;
}
