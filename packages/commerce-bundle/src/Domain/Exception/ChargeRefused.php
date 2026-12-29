<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Domain\Exception;

use RuntimeException;
use Throwable;

/**
 * The processor refused a charge without the buyer and created nothing: no money was taken, and no notification will
 * come. An `OffSessionGateway` throws it only when it is sure; any other exception leaves the outcome unknown.
 */
final class ChargeRefused extends RuntimeException
{
    public static function because(Throwable $reason): self
    {
        return new self('The processor refused the charge and took nothing: '.$reason->getMessage(), previous: $reason);
    }
}
