<?php

declare(strict_types=1);

namespace Phil\FraudSignals\Exception;

use InvalidArgumentException;

/**
 * A submission whose facts are malformed or too long. The message names the fact, never its value.
 */
final class InvalidSubmission extends InvalidArgumentException implements FraudSignalsExceptionInterface
{
}
