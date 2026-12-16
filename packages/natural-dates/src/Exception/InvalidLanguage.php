<?php

declare(strict_types=1);

namespace Phil\NaturalDates\Exception;

use LogicException;

/**
 * A language whose words or code the reader cannot use: a mistake in code, never in what a person typed.
 */
final class InvalidLanguage extends LogicException implements NaturalDatesException
{
}
