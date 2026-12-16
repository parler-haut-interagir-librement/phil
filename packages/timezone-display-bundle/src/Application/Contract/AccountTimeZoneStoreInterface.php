<?php

declare(strict_types=1);

namespace Phil\TimezoneDisplayBundle\Application\Contract;

use DateTimeZone;

/**
 * The time zone each account chose, and whether it declined the offer of its browser's zone.
 *
 * An account is named by the identifier of its Symfony user. Saving a zone clears a former refusal; declining keeps the
 * zone the account may already have.
 */
interface AccountTimeZoneStoreInterface
{
    /** The longest account identifier the stores keep, the longest key MySQL indexes in `utf8mb4`. */
    public const int MAX_ACCOUNT_LENGTH = 191;

    public function zoneOf(string $account): ?DateTimeZone;

    public function hasDeclined(string $account): bool;

    public function save(string $account, DateTimeZone $zone): void;

    public function decline(string $account): void;

    /**
     * Removes everything kept of the account; nothing happens when nothing is kept.
     */
    public function forget(string $account): void;
}
