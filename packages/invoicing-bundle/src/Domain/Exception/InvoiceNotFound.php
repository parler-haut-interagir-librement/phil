<?php

declare(strict_types=1);

namespace Phil\InvoicingBundle\Domain\Exception;

use RuntimeException;

final class InvoiceNotFound extends RuntimeException implements InvoicingExceptionInterface
{
    public static function withId(string $id): self
    {
        return new self(\sprintf('No invoice has the identifier "%s".', $id));
    }
}
