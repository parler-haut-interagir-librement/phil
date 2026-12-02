<?php

declare(strict_types=1);

namespace Phil\TrustLevels;

use DateTimeImmutable;

/**
 * A level set by hand, with who set it, why, and when. A member holds one pin at the most.
 */
final readonly class Pin
{
    public string $level;

    public string $by;

    public string $reason;

    public function __construct(
        public PinKind $kind,
        string $level,
        string $by,
        string $reason,
        public DateTimeImmutable $at,
    ) {
        $this->level = Identifier::name($level);
        $this->by = Identifier::member($by);
        $this->reason = Identifier::reason($reason);
    }
}
