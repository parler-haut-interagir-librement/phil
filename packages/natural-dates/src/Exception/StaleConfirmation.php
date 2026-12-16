<?php

declare(strict_types=1);

namespace Phil\NaturalDates\Exception;

use RuntimeException;

/**
 * A confirmation given for another reading of the text: "tomorrow" read again after midnight names another day.
 * Show the new reading and ask again.
 */
final class StaleConfirmation extends RuntimeException implements NaturalDatesException
{
}
