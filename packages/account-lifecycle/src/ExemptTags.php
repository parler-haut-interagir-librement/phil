<?php

declare(strict_types=1);

namespace Phil\AccountLifecycle;

use Phil\AccountLifecycle\Contract\ExemptionRuleInterface;

/**
 * Exempts the accounts carrying one of the tags: `service`, `admin`, `paying`, as the application names them.
 */
final readonly class ExemptTags implements ExemptionRuleInterface
{
    /** @var array<string> */
    private array $tags;

    public function __construct(string ...$tags)
    {
        $this->tags = $tags;
    }

    public function exempts(AccountSnapshot $account): bool
    {
        return [] !== array_intersect($this->tags, $account->tags);
    }
}
