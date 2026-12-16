<?php

declare(strict_types=1);

namespace Phil\ShareLinks;

use SensitiveParameter;

/**
 * A link just created, with the only copy of its token: show it to the owner once, then forget it.
 */
final readonly class IssuedLink
{
    public function __construct(public ShareLink $link, #[SensitiveParameter] public string $token)
    {
    }
}
