<?php

declare(strict_types=1);

namespace Phil\NaturalDates\Exception;

use InvalidArgumentException;

/**
 * A day or a time chosen within a reading that does not fit it.
 */
final class InvalidChoice extends InvalidArgumentException implements NaturalDatesException
{
}
