<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Tests\Unit\Fixture;

use Phil\CarpoolBundle\Domain\Enum\Refusal;
use Phil\CarpoolBundle\Domain\Exception\InputRefused;
use Phil\CarpoolBundle\Domain\Exception\NotFound;

trait AssertsRefusal
{
    /**
     * @param array<string, int|string> $parameters
     */
    private static function assertRefused(Refusal $refusal, callable $work, array $parameters = []): void
    {
        try {
            $work();
        } catch (InputRefused $inputRefused) {
            self::assertSame([$refusal, $parameters], [$inputRefused->refusal, $inputRefused->parameters]);

            return;
        }

        self::fail('Not refused: '.$refusal->value);
    }

    private static function assertNotFound(string $what, callable $work): void
    {
        try {
            $work();
        } catch (NotFound $notFound) {
            self::assertSame('No such '.$what.'.', $notFound->getMessage());

            return;
        }

        self::fail('Found: '.$what);
    }
}
