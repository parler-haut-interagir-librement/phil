<?php

declare(strict_types=1);

namespace Phil\InvoicingBundle\Domain\Exception;

use Throwable;

/**
 * Every exception of phil/invoicing-bundle, to catch them all at once.
 */
interface InvoicingExceptionInterface extends Throwable
{
}
