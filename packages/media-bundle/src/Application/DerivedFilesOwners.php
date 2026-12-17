<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Application;

use Phil\MediaBundle\Application\Contract\DerivedFiles;
use Throwable;

/**
 * The packages that derive files from media, asked together: shared by `MediaLibrary::delete()` and `MediaPurge`.
 */
final readonly class DerivedFilesOwners
{
    /**
     * @param iterable<DerivedFiles> $owners
     */
    public function __construct(
        private iterable $owners,
    ) {
    }

    public function any(): bool
    {
        return [] !== [...$this->owners];
    }

    /**
     * Asks every package to delete what it derived from the medium, even after one fails.
     *
     * @return Throwable|null the first failure
     */
    public function deleteFor(string $mediaId): ?Throwable
    {
        $failure = null;

        foreach ($this->owners as $owner) {
            try {
                $owner->deleteFor($mediaId);
            } catch (Throwable $throwable) {
                $failure ??= $throwable;
            }
        }

        return $failure;
    }
}
