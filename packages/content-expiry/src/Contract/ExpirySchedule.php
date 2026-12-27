<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Contract;

use DateTimeImmutable;
use Phil\ContentBundle\Application\Publication\Publication;

/**
 * Plans the end of an embargo and an expiry with a scheduler.
 */
interface ExpirySchedule
{
    /** Ends an embargo. */
    public const string PUBLISH = 'publish';

    /** Applies the action of the content: `Expiration::expire()`. */
    public const string EXPIRE = 'expire';

    /**
     * Plans a transition, or moves it when it is already planned.
     */
    public function plan(Publication $publication, string $transition, DateTimeImmutable $at): void;

    /**
     * Whether a transition still waits for its moment, or for another attempt.
     */
    public function isPlanned(Publication $publication, string $transition): bool;

    /**
     * Cancels one planned transition, or every one of the content in this language.
     */
    public function cancel(Publication $publication, ?string $transition = null): void;
}
