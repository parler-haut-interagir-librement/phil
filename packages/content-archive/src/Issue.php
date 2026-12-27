<?php

declare(strict_types=1);

namespace Phil\ContentArchive;

use Phil\ContentTransfer\ItemRef;

/**
 * Something to tell the person who exports or imports: the item, the reason, a sentence in English, and the field, the
 * parts simplified or the address it is about.
 */
final readonly class Issue
{
    public function __construct(
        public ItemRef $ref,
        public IssueCode $code,
        public string $message,
        public ?string $detail = null,
    ) {
    }
}
