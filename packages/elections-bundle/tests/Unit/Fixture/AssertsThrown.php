<?php

declare(strict_types=1);

namespace Phil\ElectionsBundle\Tests\Unit\Fixture;

use PHPUnit\Framework\Assert;
use Throwable;

/**
 * Checks that a call throws an exception of a class, with the message given when there is one.
 */
trait AssertsThrown
{
    /**
     * @param class-string<Throwable> $class
     */
    private static function assertThrown(string $class, ?string $message, callable $call): void
    {
        try {
            $call();
        } catch (Throwable $throwable) {
            Assert::assertInstanceOf($class, $throwable);

            if (null !== $message) {
                Assert::assertSame($message, $throwable->getMessage());
            }

            return;
        }

        Assert::fail(\sprintf('No %s was thrown.', $class));
    }
}
