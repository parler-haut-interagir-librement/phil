<?php

declare(strict_types=1);

namespace Phil\UxCss\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * The version of the npm package is written by hand: it follows the changelog, the next version it announces or, once
 * dated, the last one released.
 */
#[CoversNothing]
final class PackageJsonTest extends TestCase
{
    private const string PACKAGE = __DIR__.'/../../';

    public function testTheNpmPackageHasTheVersionAtTheTopOfTheChangelog(): void
    {
        self::assertSame(1, preg_match('/^(?:The next version is (\S+)\.|## (\d\S*) - \d{4}-\d\d-\d\d)$/m', (string) file_get_contents(self::PACKAGE.'CHANGELOG.md'), $top));
        $package = json_decode((string) file_get_contents(self::PACKAGE.'package.json'), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($package);

        self::assertSame($top[2] ?? $top[1], $package['version'] ?? null);
    }
}
