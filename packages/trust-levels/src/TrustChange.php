<?php

declare(strict_types=1);

namespace Phil\TrustLevels;

use DateTimeImmutable;

/**
 * A change of level, with the privileges it opened and those it closed, for the application to announce: "you can now
 * post links", or the explanation of a loss.
 */
final readonly class TrustChange
{
    /**
     * @param bool         $upward   Whether the new level is above the former one
     * @param list<string> $unlocked The privileges the new level opens and the former one did not
     * @param list<string> $lost     The privileges the former level opened and the new one does not
     * @param string|null  $note     The reason given by hand, for a grant, a restriction or a release
     */
    public function __construct(
        public string $member,
        public string $from,
        public string $to,
        public bool $upward,
        public ChangeReason $reason,
        public array $unlocked,
        public array $lost,
        public DateTimeImmutable $at,
        public ?string $note = null,
    ) {
    }
}
