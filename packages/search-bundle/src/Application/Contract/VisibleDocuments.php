<?php

declare(strict_types=1);

namespace Phil\SearchBundle\Application\Contract;

/**
 * A provider that checks, at each search, which of the documents found the person asking may still see: a page
 * turned private, or deleted, is shown by the index until the index learns of it — after the relay of the outbox —,
 * and a page for members only must not be shown to a visitor whatever the index holds.
 */
interface VisibleDocuments
{
    /**
     * Of these identifiers found in its index, those the person asking may see now. An identifier it does not give,
     * that of another provider of the same index, it keeps; one of its own it no longer finds, or that the person may
     * not see, it leaves out.
     *
     * @param list<string> $ids
     *
     * @return list<string>
     */
    public function visible(array $ids): array;
}
