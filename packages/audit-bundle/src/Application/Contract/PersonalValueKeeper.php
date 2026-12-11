<?php

declare(strict_types=1);

namespace Phil\AuditBundle\Application\Contract;

use Phil\AuditBundle\Domain\Chain\AuditRow;
use Phil\AuditBundle\Domain\Commitment\Salt;

/**
 * Where the application keeps, for a row a source recorded, the plaintext and the salt of a personal field whose
 * commitment the row holds: erasable storage of its own. Without one, the salt is dropped as the row is written, and
 * the field is erased from the start.
 */
interface PersonalValueKeeper
{
    /**
     * @param string $field the payload key of the commitment, such as `email.new`
     */
    public function keep(AuditRow $row, string $field, Salt $salt, string $value): void;
}
