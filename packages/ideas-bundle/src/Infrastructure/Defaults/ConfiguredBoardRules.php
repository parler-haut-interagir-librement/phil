<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Infrastructure\Defaults;

use Override;
use Phil\IdeasBundle\Application\Contract\BoardRulesInterface;
use Phil\IdeasBundle\Domain\Exception\InvalidIdea;

/**
 * The numbers of the boards as `phil_ideas` sets them: one budget and one threshold for every board, which a board
 * listed under `boards` replaces with its own.
 */
final readonly class ConfiguredBoardRules implements BoardRulesInterface
{
    /**
     * @param array<string, array{support_budget?: ?int, response_threshold?: ?int}> $boards the numbers of some boards, by key
     */
    public function __construct(
        private ?int $supportBudget = null,
        private ?int $responseThreshold = null,
        private array $boards = [],
    ) {
        foreach ([$supportBudget, ...array_column($boards, 'support_budget')] as $budget) {
            if (null !== $budget && ($budget < 1 || $budget > self::MAX_BUDGET)) {
                throw InvalidIdea::because(\sprintf('A budget of supports is 1 to %d, or none.', self::MAX_BUDGET));
            }
        }

        foreach ([$responseThreshold, ...array_column($boards, 'response_threshold')] as $threshold) {
            if (null !== $threshold && ($threshold < 1 || $threshold > self::MAX_THRESHOLD)) {
                throw InvalidIdea::because(\sprintf('A response threshold is 1 to %d supports, or none.', self::MAX_THRESHOLD));
            }
        }
    }

    #[Override]
    public function supportBudget(string $board): ?int
    {
        return \array_key_exists($board, $this->boards) && \array_key_exists('support_budget', $this->boards[$board])
            ? $this->boards[$board]['support_budget']
            : $this->supportBudget;
    }

    #[Override]
    public function responseThreshold(string $board): ?int
    {
        return \array_key_exists($board, $this->boards) && \array_key_exists('response_threshold', $this->boards[$board])
            ? $this->boards[$board]['response_threshold']
            : $this->responseThreshold;
    }
}
