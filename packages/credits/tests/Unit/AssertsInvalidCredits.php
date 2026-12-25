<?php

declare(strict_types=1);

namespace Phil\Credits\Tests\Unit;

use Closure;
use Phil\Credits\Exception\InvalidCredits;

trait AssertsInvalidCredits
{
    /**
     * @param Closure(): mixed $build
     */
    private static function assertInvalid(string $reason, Closure $build, string $path = ''): void
    {
        try {
            $build();
        } catch (InvalidCredits $invalidCredits) {
            self::assertSame([$path, $reason], [$invalidCredits->path, $invalidCredits->reason]);
            self::assertSame('The credits are invalid'.('' === $path ? '' : ' at '.$path).': '.$reason.'.', $invalidCredits->getMessage());

            return;
        }

        self::fail('The credits were accepted: '.$reason);
    }
}
