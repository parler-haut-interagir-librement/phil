<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Tests\Unit\Fixture;

use Phil\ClassifiedsBundle\Domain\Exception\AdProblem;
use Phil\ClassifiedsBundle\Domain\Exception\InvalidAd;
use Phil\Listings\Exception\ForbiddenTransition;
use PHPUnit\Framework\TestCase;
use Throwable;

/**
 * @phpstan-require-extends TestCase
 */
trait AssertsRefusal
{
    /**
     * @param callable(): mixed $act
     */
    private static function assertProblem(AdProblem $problem, callable $act, ?string $field = null, string $message = ''): void
    {
        try {
            $act();
        } catch (InvalidAd $invalidAd) {
            self::assertSame([$problem, $field], [$invalidAd->problem, $invalidAd->field], $message);

            return;
        }

        self::fail(\sprintf('Nothing was refused as "%s". %s', $problem->value, $message));
    }

    /**
     * @param callable(): mixed $act
     */
    private static function assertForbidden(callable $act): void
    {
        self::assertThrows(ForbiddenTransition::class, $act);
    }

    /**
     * @param class-string      $class
     * @param callable(): mixed $act
     */
    private static function assertThrows(string $class, callable $act, string $message = ''): void
    {
        try {
            $act();
        } catch (Throwable $throwable) {
            self::assertInstanceOf($class, $throwable, $message);

            return;
        }

        self::fail('Nothing was refused. '.$message);
    }
}
