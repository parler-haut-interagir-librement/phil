<?php

declare(strict_types=1);

namespace Phil\DigitalDownloads;

/**
 * One purchase on a buyer's download page: the right, its product as sold now, and the files the buyer may download.
 */
final readonly class Holding
{
    /**
     * @param list<File> $files
     */
    public function __construct(
        public Entitlement $entitlement,
        public Product $product,
        public array $files,
    ) {
    }
}
