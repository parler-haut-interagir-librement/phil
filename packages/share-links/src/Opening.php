<?php

declare(strict_types=1);

namespace Phil\ShareLinks;

/**
 * The answer to a visitor who follows a link: the link it opened, or why it did not. A refused opening keeps the
 * link when it was found, so a page can say that it expired or ask for its password.
 */
final readonly class Opening
{
    private function __construct(public ?ShareLink $link, public ?Refusal $refusal)
    {
    }

    public static function granted(ShareLink $link): self
    {
        return new self($link, null);
    }

    public static function refused(Refusal $refusal, ?ShareLink $link = null): self
    {
        return new self($link, $refusal);
    }

    public function isGranted(): bool
    {
        return !$this->refusal instanceof Refusal;
    }
}
