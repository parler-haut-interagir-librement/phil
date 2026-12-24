<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Application;

use SensitiveParameter;

/**
 * A claim link just issued: the absolute address to send, which holds the token and is never stored, and the identifier
 * another link is issued by when that one could not be sent.
 */
final readonly class ClaimLink
{
    /**
     * @param string $id at most 255 characters, as the adapter of `ClaimLinks` names it
     */
    public function __construct(
        public string $id,
        #[SensitiveParameter]
        public string $url,
    ) {
    }
}
