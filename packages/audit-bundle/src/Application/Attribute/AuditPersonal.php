<?php

declare(strict_types=1);

namespace Phil\AuditBundle\Application\Attribute;

use Attribute;

/**
 * A property of an `Auditable` entity that holds personal information: the Doctrine source writes a salted commitment
 * of each of its values, never the value, and hands the salt to the `PersonalValueKeeper` when there is one.
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final readonly class AuditPersonal
{
}
