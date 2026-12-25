<?php

declare(strict_types=1);

namespace Phil\ErrorTrackingBundle\Tests\Unit\Fixture\Exception;

use Phil\ErrorTrackingBundle\Tests\Unit\Fixture\Conflict;
use RuntimeException;

final class ConflictingEdit extends RuntimeException implements Conflict
{
}
