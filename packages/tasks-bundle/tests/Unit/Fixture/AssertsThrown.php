<?php

declare(strict_types=1);

namespace Phil\TasksBundle\Tests\Unit\Fixture;

use PHPUnit\Framework\Assert;
use Throwable;

/**
 * Checks that a call throws an exception of a class, whose message holds the words given when there are some.
 */
trait AssertsThrown
{
    /**
     * @param class-string<Throwable> $class
     */
    protected static function assertThrown(string $class, ?string $message, callable $call): void
    {
        try {
            $call();
        } catch (Throwable $throwable) {
            Assert::assertInstanceOf($class, $throwable);

            if (null !== $message) {
                Assert::assertStringContainsString($message, $throwable->getMessage());
            }

            return;
        }

        Assert::fail(\sprintf('No %s was thrown.', $class));
    }
}
