<?php

declare(strict_types=1);

namespace Phil\FormsBundle\Application;

/**
 * What a personal link opens: for whom, and whether they answered already.
 */
final readonly class LinkAccess
{
    public function __construct(
        public string $recipient,
        public bool $answered,
    ) {
    }
}
