<?php

declare(strict_types=1);

namespace Phil\ZipReader\Exception;

use InvalidArgumentException;

final class InvalidLimits extends InvalidArgumentException implements ZipReaderException
{
}
