<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Tests\Unit\Fixture;

use Closure;
use Phil\EditorialCalendarBundle\Domain\Enum\Refusal;
use Phil\EditorialCalendarBundle\Domain\Exception\InputRefused;

/**
 * Reads why something was refused.
 */
trait AssertsRefusal
{
    /**
     * @param Closure(): mixed          $attempt
     * @param array<string, int|string> $parameters
     */
    protected static function assertRefused(Refusal $refusal, Closure $attempt, array $parameters = []): InputRefused
    {
        try {
            $attempt();
        } catch (InputRefused $inputRefused) {
            self::assertSame($refusal, $inputRefused->refusal);
            self::assertSame($parameters, $inputRefused->parameters);

            return $inputRefused;
        }

        self::fail('Nothing was refused; '.$refusal->value.' was expected.');
    }
}
