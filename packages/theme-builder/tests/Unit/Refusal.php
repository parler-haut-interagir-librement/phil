<?php

declare(strict_types=1);

namespace Phil\ThemeBuilder\Tests\Unit;

use Phil\ThemeBuilder\Exception\ThemeBuilderExceptionInterface;
use PHPUnit\Framework\Assert;

/**
 * What the package says when it refuses something.
 */
final class Refusal
{
    private function __construct()
    {
    }

    /**
     * @param class-string<ThemeBuilderExceptionInterface> $class
     * @param callable(): mixed                            $call
     */
    public static function message(string $class, callable $call): string
    {
        try {
            $call();
        } catch (ThemeBuilderExceptionInterface $themeBuilderException) {
            Assert::assertInstanceOf($class, $themeBuilderException);

            return $themeBuilderException->getMessage();
        }

        Assert::fail('Nothing was refused.');
    }
}
