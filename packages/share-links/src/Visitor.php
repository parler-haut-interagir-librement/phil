<?php

declare(strict_types=1);

namespace Phil\ShareLinks;

use SensitiveParameter;

/**
 * Who opens a link, read from the request only to tell the visitors of a day apart: neither value is kept.
 */
final readonly class Visitor
{
    public function __construct(
        #[SensitiveParameter]
        public string $ipAddress,
        #[SensitiveParameter]
        public string $userAgent,
    ) {
    }
}
