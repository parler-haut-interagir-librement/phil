<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Action;

use Override;
use Phil\ContentBundle\Application\Publication\Publication;
use Phil\ContentExpiry\Contract\ExpiryAction;

/**
 * Leaves the content online, shown as expired.
 */
final readonly class MarkExpired implements ExpiryAction
{
    public const string NAME = 'mark';

    #[Override]
    public function name(): string
    {
        return self::NAME;
    }

    #[Override]
    public function hides(): bool
    {
        return false;
    }

    #[Override]
    public function apply(Publication $publication, ?string $target): void
    {
        // The date alone makes the content expired.
    }
}
