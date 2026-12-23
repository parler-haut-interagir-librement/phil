<?php

declare(strict_types=1);

namespace Phil\FormsBundle\Domain\Contract;

/**
 * Where the application keeps the files attached to entries. Its service, aliased as this port, lets the bundle delete a
 * file with the entry it belongs to.
 */
interface AttachmentStore
{
    /**
     * Deletes the file; a file already gone is deleted. A failure is thrown, and the deletion tried again later.
     */
    public function delete(string $reference): void;
}
