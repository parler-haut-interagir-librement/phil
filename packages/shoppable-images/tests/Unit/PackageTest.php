<?php

declare(strict_types=1);

namespace Phil\ShoppableImages\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * The smoke test of a package being written: its namespace is autoloaded from `src/`.
 */
#[CoversNothing]
final class PackageTest extends TestCase
{
    public function testTheNamespaceIsAutoloadedFromSrc(): void
    {
        $directory = \dirname(__DIR__, 2);
        $composer = json_decode((string) file_get_contents($directory.'/composer.json'), true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($composer);
        $autoload = $composer['autoload'] ?? null;

        self::assertSame(['psr-4' => ['Phil\\ShoppableImages\\' => 'src/']], $autoload);
        self::assertDirectoryExists($directory.'/src');
    }

    /**
     * In dvh, a height follows the bars of a phone's browser, and a card jumps while the page scrolls.
     */
    public function testNoHeightFollowsTheBarsOfAPhone(): void
    {
        foreach (['shoppable-image', 'shoppable-editor'] as $sheet) {
            self::assertStringNotContainsString('dvh', (string) file_get_contents(\dirname(__DIR__, 2).'/assets/styles/'.$sheet.'.css'));
        }
    }
}
