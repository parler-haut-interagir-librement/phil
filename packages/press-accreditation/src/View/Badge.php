<?php

declare(strict_types=1);

namespace Phil\PressAccreditation\View;

use Phil\PressAccreditation\Role;

/**
 * What a press badge and the list at the door show of an accredited person, and nothing more: no contact, no proof,
 * no history.
 */
final readonly class Badge
{
    /**
     * @param positive-int     $number
     * @param non-empty-string $applicant
     * @param non-empty-string $name
     * @param non-empty-string $outlet
     */
    public function __construct(
        public int $number,
        public string $applicant,
        public string $name,
        public string $outlet,
        public Role $role,
    ) {
    }
}
