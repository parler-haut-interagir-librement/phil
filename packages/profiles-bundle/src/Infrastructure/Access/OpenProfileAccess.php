<?php

declare(strict_types=1);

namespace Phil\ProfilesBundle\Infrastructure\Access;

use Override;
use Phil\ProfilesBundle\Application\Contract\ProfileAccessInterface;
use Phil\ProfilesBundle\Domain\ValueObject\Viewer;

/**
 * Keeps no profile from anyone beyond its audience.
 */
final readonly class OpenProfileAccess implements ProfileAccessInterface
{
    #[Override]
    public function hides(string $owner, Viewer $viewer): bool
    {
        return false;
    }
}
