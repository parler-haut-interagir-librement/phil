<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Domain\Capability;

use Phil\DirectoryBundle\Domain\Exception\ListingRefused;

/**
 * @phpstan-require-implements EditedByCapable
 */
trait EditedByTrait
{
    private ?string $editedBy = null;

    public function getEditedBy(): ?string
    {
        return $this->editedBy;
    }

    public function setEditedBy(?string $editedBy): void
    {
        if (null !== $editedBy && 1 !== preg_match('/\A.{0,255}\z/us', $editedBy)) {
            throw ListingRefused::because('Whoever writes a version is named by at most 255 characters of valid UTF-8.');
        }

        $this->editedBy = $editedBy;
    }
}
