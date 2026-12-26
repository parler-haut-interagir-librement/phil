<?php

declare(strict_types=1);

namespace Phil\OrganizationsBundle\Application\Exception;

use Phil\OrganizationsBundle\Domain\Exception\OrganizationsException;
use RuntimeException;

/**
 * The identifier given to create an organization is already another's.
 */
final class OrganizationExists extends RuntimeException implements OrganizationsException
{
    public static function named(string $id): self
    {
        return new self(\sprintf('An organization "%s" exists already.', $id));
    }
}
