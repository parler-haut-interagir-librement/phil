<?php

declare(strict_types=1);

namespace Phil\InvoicingBundle\Tests\Fixture\Exception;

use Doctrine\DBAL\Exception\RetryableException;
use RuntimeException;

/**
 * What a database throws when it gives a transaction up for another one.
 */
final class GivenUp extends RuntimeException implements RetryableException
{
}
