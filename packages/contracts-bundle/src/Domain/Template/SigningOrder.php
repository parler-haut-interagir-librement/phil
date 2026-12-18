<?php

declare(strict_types=1);

namespace Phil\ContractsBundle\Domain\Template;

/**
 * Whether the signers sign one after the other, in the order of the template's roles, or all at once.
 */
enum SigningOrder: string
{
    case Sequential = 'sequential';
    case Parallel = 'parallel';
}
