<?php

declare(strict_types=1);

namespace Phil\PressAccreditation;

use DateTimeImmutable;
use Phil\PressAccreditation\Exception\InvalidAccreditation;
use Phil\PressAccreditation\Internal\Rules;

/**
 * One change of a request, for its audit trail: the status it reached, when, which reviewer decided it, and why.
 * The applicant's own steps — asking, appealing, cancelling — name no reviewer.
 */
final readonly class Step
{
    /**
     * @param non-empty-string|null $by
     */
    private function __construct(
        public Status $status,
        public DateTimeImmutable $at,
        public ?string $by,
        public ?Reason $reason,
    ) {
    }

    /**
     * @param DateTimeImmutable $at     kept to the second, with its offset
     * @param string|null       $by     the application's opaque id of the reviewer; `null` for the applicant's steps
     * @param Reason|null       $reason told to the applicant when a request is refused or an accreditation withdrawn
     *
     * @throws InvalidAccreditation when the reviewer breaks the rule of ids
     */
    public static function of(Status $status, DateTimeImmutable $at, ?string $by = null, ?Reason $reason = null): self
    {
        return new self($status, Rules::moment($at), null === $by ? null : Rules::id($by, 'a reviewer'), $reason);
    }
}
