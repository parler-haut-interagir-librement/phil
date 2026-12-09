<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Application;

use Override;
use Phil\WebmentionBundle\Application\Contract\ApprovalPolicy;
use Phil\WebmentionBundle\Domain\Mention;

/**
 * Shows at once the mentions of the domains given, and of their subdomains; holds every other one for a moderator,
 * since anyone can send a mention. `approveAll` shows them all, for a site that moderates after the fact.
 */
final readonly class TrustedSources implements ApprovalPolicy
{
    /**
     * @param list<string> $domains
     */
    public function __construct(
        private array $domains = [],
        private bool $approveAll = false,
    ) {
    }

    #[Override]
    public function approves(Mention $mention): bool
    {
        return $this->approveAll || $mention->source->isOn(...$this->domains);
    }
}
