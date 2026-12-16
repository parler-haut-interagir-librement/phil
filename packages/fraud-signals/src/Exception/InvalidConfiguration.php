<?php

declare(strict_types=1);

namespace Phil\FraudSignals\Exception;

use InvalidArgumentException;

/**
 * A signal, a policy or a secret out of its bounds, refused when the service is built rather than at the first
 * assessment.
 */
final class InvalidConfiguration extends InvalidArgumentException implements FraudSignalsExceptionInterface
{
}
