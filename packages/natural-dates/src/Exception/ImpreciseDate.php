<?php

declare(strict_types=1);

namespace Phil\NaturalDates\Exception;

use LogicException;

/**
 * A moment asked of a period: ask the person to choose a day and a time within it.
 */
final class ImpreciseDate extends LogicException implements NaturalDatesException
{
}
