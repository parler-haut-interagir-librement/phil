<?php

declare(strict_types=1);

namespace Phil\QaBundle\Application\Contract;

/**
 * What the measures the members take against one another let through between a member and the author of a post. A
 * refusal is never explained to the one refused, who would learn that a measure exists.
 */
interface InteractionsInterface
{
    public function mayAnswer(string $member, string $author): bool;

    public function mayVote(string $member, string $author): bool;
}
