<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Application\Contract;

/**
 * The numbers of a board: the supports a member may have active on it, and the supports after which an idea awaits an
 * official response. The default reads them from `phil_ideas`; an application that keeps them per board elsewhere
 * implements it and names the service in `phil_ideas.board_rules`.
 */
interface BoardRulesInterface
{
    /** The largest budget of supports. */
    public const int MAX_BUDGET = 1000;

    /** The largest response threshold. */
    public const int MAX_THRESHOLD = 1_000_000;

    /**
     * The supports a member may have active on the board, 1 to 1,000; null for no limit.
     */
    public function supportBudget(string $board): ?int;

    /**
     * The supports after which an idea of the board awaits an official response, 1 to 1,000,000; null for none.
     */
    public function responseThreshold(string $board): ?int;
}
