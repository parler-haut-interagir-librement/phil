<?php

declare(strict_types=1);

namespace Phil\AuditBundle\Application\Attribute;

use Attribute;

/**
 * A property of an `Auditable` entity left out of the changes the Doctrine source records: neither its old value nor
 * its new one is written, and a change of it alone records nothing.
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final readonly class AuditIgnore
{
}
