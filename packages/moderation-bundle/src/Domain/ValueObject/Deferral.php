<?php

declare(strict_types=1);

namespace Phil\ModerationBundle\Domain\ValueObject;

use DateInterval;
use DateTimeImmutable;
use Phil\ModerationBundle\Domain\Exception\InvalidModeration;
use Phil\ModerationBundle\Domain\Identifiers;

/**
 * A target whose reports a moderator set aside until a date, with the motive: it leaves the queue, distinct from a
 * dismissal, and comes back on its own when the date comes. At most `MAX_DAYS` ahead, so that no report is buried.
 */
final readonly class Deferral
{
    public const int MAX_REASON_LENGTH = 500;

    public const int MAX_DAYS = 90;

    public string $reason;

    public function __construct(
        public TargetReference $target,
        ?string $reason,
        public DateTimeImmutable $resumeAt,
        public ?MemberId $deferredBy,
        public string $role,
        public DateTimeImmutable $deferredAt,
    ) {
        Identifiers::code($role, 'a role');
        $this->reason = Identifiers::text($reason, self::MAX_REASON_LENGTH, 'A motive')
            ?? throw InvalidModeration::because('A deferral says why the reports wait.');

        if ($resumeAt <= $deferredAt) {
            throw InvalidModeration::because('A deferral resumes after the moment it is made.');
        }

        if ($resumeAt > $deferredAt->add(new DateInterval('P'.self::MAX_DAYS.'D'))) {
            throw InvalidModeration::because(\sprintf('A deferral resumes within %d days.', self::MAX_DAYS));
        }
    }

    public function isPendingAt(DateTimeImmutable $now): bool
    {
        return $this->resumeAt > $now;
    }
}
