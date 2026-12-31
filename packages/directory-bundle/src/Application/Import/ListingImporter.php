<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Application\Import;

use Phil\ContentBundle\Domain\ValueObject\ContentReference;
use Phil\Ddd\Exception\DomainError;
use Phil\DirectoryBundle\Application\Contract\ImportedListings;
use Phil\DirectoryBundle\Application\Directory;

/**
 * Creates listings in a batch, each in its own transaction: one refused leaves the others, and is told in the report. A
 * key imported before is left as it is, so that an import stopped halfway, or corrected, runs again.
 *
 * The listings are read one at a time, from a generator if need be. The entity manager is cleared as the import goes:
 * an entity the caller holds is detached.
 */
final readonly class ListingImporter
{
    /** How many listings are imported between two releases of the memory they take. */
    public const int BATCH = 50;

    public function __construct(
        private Directory $directory,
        private ImportedListings $imported,
    ) {
    }

    /**
     * @param iterable<ImportedListing> $listings those a relation names before those that name them
     */
    public function import(iterable $listings): ImportReport
    {
        $created = [];
        $known = [];
        $refused = [];
        $read = 0;

        foreach ($listings as $listing) {
            if (isset($created[$listing->key])) {
                $refused[$listing->key] = 'The key is given twice: only the first listing was imported.';

                continue;
            }

            $reference = $this->imported->find($listing->key);

            if ($reference instanceof ContentReference) {
                $known[$listing->key] = $reference;

                continue;
            }

            try {
                $created[$listing->key] = $this->directory->import($listing);
            } catch (DomainError $error) {
                $refused[$listing->key] = $error->getMessage();
            }

            if (self::BATCH === ++$read) {
                $this->imported->release();
                $read = 0;
            }
        }

        $this->imported->release();

        return new ImportReport($created, $known, $refused);
    }
}
