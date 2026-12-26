<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Tests\Unit\Fixture;

use Closure;
use Phil\PodcastBundle\Domain\Enum\Refusal;
use Phil\PodcastBundle\Domain\Exception\InputRefused;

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
            self::assertSame('Refused: '.$refusal->value.'.', $inputRefused->getMessage());

            return $inputRefused;
        }

        self::fail('Nothing was refused; '.$refusal->value.' was expected.');
    }
}
