<?php

declare(strict_types=1);

namespace Phil\SearchConsoleBundle\Domain\Exception;

use InvalidArgumentException;

/**
 * The settings of a property, or the figures of a day, are not ones the bundle copies: a name, a search type, a
 * dimension, a count or a day out of bounds.
 */
final class InvalidSettings extends InvalidArgumentException implements SearchConsoleBundleException
{
}
