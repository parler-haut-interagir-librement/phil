<?php

declare(strict_types=1);

namespace Phil\ApiKeysBundle\Application;

use Phil\ApiKeysBundle\Domain\Model\ApiToken;

/**
 * The tokens of an owner as a page shows them, the newest first, and whether some are left out.
 */
final readonly class TokenListing
{
    /**
     * @param list<ApiToken> $tokens
     */
    public function __construct(
        public array $tokens,
        public bool $partial,
    ) {
    }
}
