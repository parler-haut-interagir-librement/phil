<?php

declare(strict_types=1);

namespace Phil\FormsBundle\Tests\Unit\Fixtures;

use Override;
use Phil\FormsBundle\Domain\Contract\AttachmentStore;
use RuntimeException;

/**
 * A store of files that keeps what it deleted, and fails for the references it is told to.
 */
final class RecordingStore implements AttachmentStore
{
    /** @var list<string> */
    public array $deleted = [];

    /** @var list<string> */
    public array $failing = [];

    #[Override]
    public function delete(string $reference): void
    {
        if (\in_array($reference, $this->failing, true)) {
            throw new RuntimeException('Cannot delete '.$reference);
        }

        $this->deleted[] = $reference;
    }
}
