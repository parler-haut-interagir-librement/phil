<?php

declare(strict_types=1);

namespace Phil\FormsBundle\Domain\Contract;

use Phil\FormsBundle\Domain\Exception\InvalidAttachment;
use Phil\FormsBundle\Domain\Model\Entry;

/**
 * The files the application attaches to entries, deleted with them — erased, purged or removed with their form.
 */
interface EntryAttachments
{
    /**
     * @param string $reference what the `AttachmentStore` deletes the file by — a path, a key of its storage —: 1 to 255
     *                          characters, for one entry only
     *
     * @throws InvalidAttachment when the reference is out of bounds or already attached, or no `AttachmentStore` could
     *                           delete the file
     */
    public function attach(Entry $entry, string $reference): void;

    /**
     * @return list<string> the references, in the order they were attached
     */
    public function of(Entry $entry): array;

    /**
     * Deletes the files whose entry is gone.
     *
     * @return int how many files are left, their deletion having failed
     */
    public function clean(): int;
}
