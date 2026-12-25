<?php

declare(strict_types=1);

namespace Phil\ErrorTrackingBundle\Tests\Unit\Fixture;

use Override;
use Phil\ErrorTracking\Contract\CaptureThrottle;

/**
 * A throttle that counts each key and allows it up to a limit.
 */
final class CountingThrottle implements CaptureThrottle
{
    /**
     * @var array<string, int>
     */
    public array $asked = [];

    public function __construct(
        private readonly int $limit = \PHP_INT_MAX,
    ) {
    }

    #[Override]
    public function allow(string $key): bool
    {
        $this->asked[$key] = ($this->asked[$key] ?? 0) + 1;

        return $this->asked[$key] <= $this->limit;
    }
}
