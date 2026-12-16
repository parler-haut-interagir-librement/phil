<?php

declare(strict_types=1);

namespace Phil\FraudSignals\Exception;

use InvalidArgumentException;

/**
 * A list of addresses or domains that cannot be read: too long, or a line that holds no address or domain.
 */
final class InvalidList extends InvalidArgumentException implements FraudSignalsExceptionInterface
{
    /**
     * @param int $listLine the line of the list at fault, from 1, or 0 when the whole list is
     */
    public function __construct(string $message, public readonly int $listLine = 0)
    {
        parent::__construct($message);
    }
}
