<?php

declare(strict_types=1);

namespace Phil\PageProtection;

use Phil\Rules\Evaluation\Step;

/**
 * Whether a person may make a gesture on a page, and the protection to show: the one that stops them, or the strictest
 * when they pass — "protected, but you may edit". A page without protection shows none. The explanation holds the
 * decisive leaves of the level's rule.
 */
final readonly class ProtectionDecision
{
    /**
     * @param list<Step> $explanation
     */
    public function __construct(
        public bool $allowed,
        public ?Protection $protection = null,
        public array $explanation = [],
    ) {
    }

    public function isProtected(): bool
    {
        return $this->protection instanceof Protection;
    }

    /**
     * The page whose protection cascades to this one, or null when the protection is the page's own or there is none.
     */
    public function cascadedFrom(string $subject): ?string
    {
        return $this->protection instanceof Protection && $this->protection->subject !== $subject ? $this->protection->subject : null;
    }
}
