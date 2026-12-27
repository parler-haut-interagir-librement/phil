<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Tests\Unit\Fixture;

use Closure;
use Phil\SpeakersBundle\Domain\Enum\Refusal;
use Phil\SpeakersBundle\Domain\Exception\InputRefused;
use Phil\SpeakersBundle\Domain\Exception\NotFound;

trait Refused
{
    /**
     * @param Closure(): mixed          $work
     * @param array<string, int|string> $parameters
     */
    private static function assertRefused(Refusal $refusal, Closure $work, array $parameters = []): void
    {
        try {
            $work();
        } catch (InputRefused $inputRefused) {
            self::assertSame([$refusal, $parameters], [$inputRefused->refusal, $inputRefused->parameters]);

            return;
        }

        self::fail('Not refused: '.$refusal->value);
    }

    /**
     * @param Closure(): mixed $work
     */
    private static function assertNotFound(string $what, Closure $work): void
    {
        try {
            $work();
        } catch (NotFound $notFound) {
            self::assertSame(\sprintf('No such %s.', $what), $notFound->getMessage());

            return;
        }

        self::fail('Found: '.$what);
    }
}
