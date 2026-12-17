<?php

declare(strict_types=1);

namespace Phil\Shifts\Clearance;

use DateTimeImmutable;
use DateTimeZone;
use Phil\Shifts\Exception\InvalidShift;
use Phil\Shifts\Shift\Identifier;

/**
 * The background check of a volunteer who works with minors: its date and its result, nothing else — not the
 * report, not what it found, not who ran it. How long it holds is the requirements' choice, so that a change of
 * policy applies to the checks already recorded.
 */
final readonly class BackgroundCheck
{
    public DateTimeImmutable $checkedAt;

    /**
     * @throws InvalidShift when the volunteer is not an identifier
     */
    public function __construct(
        public string $volunteer,
        DateTimeImmutable $checkedAt,
        public CheckResult $result,
    ) {
        Identifier::volunteer($volunteer);
        $this->checkedAt = $checkedAt->setTimezone(new DateTimeZone('UTC'));
    }

    public function isCleared(): bool
    {
        return CheckResult::Cleared === $this->result;
    }
}
