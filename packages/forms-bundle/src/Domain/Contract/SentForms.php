<?php

declare(strict_types=1);

namespace Phil\FormsBundle\Domain\Contract;

/**
 * Whether a page was already sent and its entry kept, by the key `SentKeys` gives to the page and its values.
 */
interface SentForms
{
    public function wasSent(string $sentKey): bool;
}
