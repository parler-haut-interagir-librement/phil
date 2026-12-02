<?php

declare(strict_types=1);

namespace Phil\QaBundle\Infrastructure\Policy;

use Override;
use Phil\QaBundle\Application\Contract\QaPolicyInterface;
use Phil\QaBundle\Domain\Enum\QaAction;

/**
 * Every member asks, answers and votes everywhere; the moderators are the members listed, in every section.
 */
final readonly class OpenQaPolicy implements QaPolicyInterface
{
    /**
     * @param list<string> $moderators
     */
    public function __construct(
        private array $moderators = [],
    ) {
    }

    #[Override]
    public function refusal(QaAction $action, string $member, string $section): ?string
    {
        return null;
    }

    #[Override]
    public function moderates(string $member, string $section): bool
    {
        return \in_array($member, $this->moderators, true);
    }
}
