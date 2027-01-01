<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Domain\ValueObject;

use Phil\Ddd\Identifier\Identifier;

/**
 * The identifier of a claim on a listing, a UUIDv7.
 */
final readonly class ClaimId extends Identifier
{
}
