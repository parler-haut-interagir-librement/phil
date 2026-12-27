<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\State;

use DateTimeImmutable;
use Phil\ContentBundle\Application\Publication\Publication;
use Phil\ContentExpiry\Record\ExpiryRecord;

/**
 * How a content stands in one language at one instant.
 */
final readonly class ExpiryState
{
    /**
     * @param Age|null $age                      since it was last published, when it is online
     * @param bool     $isDated                  whether readers are told its age
     * @param bool     $changedSinceVerification whether another version is online than the one verified
     */
    public function __construct(
        public Publication $publication,
        public ExpiryStatus $status,
        public bool $isOnline,
        public ?int $liveVersion,
        public ?DateTimeImmutable $publishedAt,
        public ?Age $age,
        public bool $isDated,
        public bool $changedSinceVerification,
        public ?ExpiryRecord $record,
    ) {
    }

    /**
     * Whether readers are shown a notice: the content is expired, no longer verified, or dated.
     */
    public function warnsReaders(): bool
    {
        return $this->isDated || ExpiryStatus::Expired === $this->status || ExpiryStatus::Unverified === $this->status;
    }
}
