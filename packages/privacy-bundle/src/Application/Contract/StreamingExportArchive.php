<?php

declare(strict_types=1);

namespace Phil\PrivacyBundle\Application\Contract;

use DateTimeImmutable;

/**
 * An archive that writes and reads an export piece by piece, so that none is ever whole in memory. An account deletion
 * writes through it when the archive it is given implements it, and through `put()` otherwise.
 */
interface StreamingExportArchive extends ExportArchive
{
    /**
     * Writes the pieces as they come. The export exists once the last one is written: pieces that end in an exception
     * leave nothing, and an export already under the reference as it was.
     *
     * @param iterable<string> $pieces
     */
    public function write(string $reference, iterable $pieces, DateTimeImmutable $expiresAt): void;

    /**
     * The pieces of an export, null when it is absent, has expired or was altered: known before the first piece is
     * given, so that a response never starts with an export that cannot be finished.
     *
     * @return iterable<string>|null
     */
    public function read(string $reference): ?iterable;
}
