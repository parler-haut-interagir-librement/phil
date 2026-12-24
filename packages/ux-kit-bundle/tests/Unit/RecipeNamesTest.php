<?php

declare(strict_types=1);

namespace Phil\UxKitBundle\Tests\Unit;

use Phil\UxKitBundle\Application\RecipeNames;
use Phil\UxKitBundle\Infrastructure\Twig\KitExtension;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(RecipeNames::class)]
#[CoversClass(KitExtension::class)]
final class RecipeNamesTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function subdirectories(): iterable
    {
        yield 'the components directory itself' => ['', 'Field:Label'];
        yield 'a slash alone' => ['/', 'Field:Label'];
        yield 'a subdirectory' => ['ui', 'ui:Field:Label'];
        yield 'a subdirectory between slashes' => ['/ui/', 'ui:Field:Label'];
        yield 'two levels' => ['ui/kit', 'ui:kit:Field:Label'];
    }

    #[DataProvider('subdirectories')]
    public function testARecipeIsNamedAfterItsSubdirectory(string $subdirectory, string $name): void
    {
        self::assertSame($name, new KitExtension(new RecipeNames($subdirectory))->name('Field:Label'));
    }

    public function testNoSubdirectoryIsTheDefault(): void
    {
        self::assertSame('Button', new RecipeNames()->name('Button'));
    }
}
