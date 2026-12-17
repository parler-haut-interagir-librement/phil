<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Tests\Unit\Fixtures;

use Override;
use Phil\MediaBundle\Application\Contract\DerivedFiles;
use RuntimeException;

/**
 * Files derived by another package, whose first `$failures` deletions fail.
 */
final class FailingDerivedFiles implements DerivedFiles
{
    /** @var list<string> every medium asked for */
    public array $asked = [];

    /** @var list<string> the media whose files were deleted */
    public array $deleted = [];

    public function __construct(
        private int $failures = 0,
        private readonly string $message = 'The disk is gone.',
    ) {
    }

    #[Override]
    public function deleteFor(string $mediaId): void
    {
        $this->asked[] = $mediaId;

        if ($this->failures-- > 0) {
            throw new RuntimeException($this->message);
        }

        $this->deleted[] = $mediaId;
    }
}
