<?php

declare(strict_types=1);

namespace Phil\OpenData;

/**
 * A dataset taken down with all its versions, and why.
 */
final readonly class Withdrawal
{
    /**
     * @param int $versions the versions withdrawn by this withdrawal, the earlier ones not counted
     */
    public function __construct(
        public string $datasetId,
        public string $reason,
        public int $versions,
        public ?AnonymizationStatus $status = null,
    ) {
    }
}
