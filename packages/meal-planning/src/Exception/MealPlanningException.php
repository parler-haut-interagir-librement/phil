<?php

declare(strict_types=1);

namespace Phil\MealPlanning\Exception;

use Throwable;

/**
 * Every exception the library throws, so that an application maps them in one place.
 */
interface MealPlanningException extends Throwable
{
}
