<?php

declare(strict_types=1);

namespace Phil\OpenData;

/**
 * A dataset as the catalogue lists it: its latest version still published, and the day of its earliest one.
 */
final readonly class PublishedDataset
{
    public function __construct(
        public Dataset $dataset,
        public Version $latest,
        public string $firstPublished,
    ) {
    }
}
