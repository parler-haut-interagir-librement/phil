<?php

declare(strict_types=1);

namespace Phil\LandingPages;

use DateTimeImmutable;
use Phil\LandingPages\Exception\InvalidLandingPage;

/**
 * When a campaign's page is shown: from its publication, up to its expiry, both optional. A page without an end stays
 * live; most campaign pages end with their campaign.
 */
final readonly class Schedule
{
    /**
     * @param DateTimeImmutable|null $publishedFrom the first moment the page is live
     * @param DateTimeImmutable|null $expiresAt     the first moment the page is no longer live
     *
     * @throws InvalidLandingPage when the page would expire before it is published
     */
    public function __construct(
        public ?DateTimeImmutable $publishedFrom = null,
        public ?DateTimeImmutable $expiresAt = null,
    ) {
        if ($publishedFrom instanceof DateTimeImmutable && $expiresAt instanceof DateTimeImmutable && $expiresAt <= $publishedFrom) {
            throw InvalidLandingPage::because('A page expires after it is published.');
        }
    }

    public function stateAt(DateTimeImmutable $now): PageState
    {
        if ($this->publishedFrom instanceof DateTimeImmutable && $now < $this->publishedFrom) {
            return PageState::Scheduled;
        }

        if ($this->expiresAt instanceof DateTimeImmutable && $now >= $this->expiresAt) {
            return PageState::Expired;
        }

        return PageState::Live;
    }
}
