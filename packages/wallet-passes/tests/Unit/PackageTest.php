<?php

declare(strict_types=1);

namespace Phil\WalletPasses\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * The namespace of the package is autoloaded from `src/`.
 */
#[CoversNothing]
final class PackageTest extends TestCase
{
    public function testTheNamespaceIsAutoloadedFromSrc(): void
    {
        $directory = \dirname(__DIR__, 2);
        $composer = json_decode((string) file_get_contents($directory.'/composer.json'), true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($composer);

        self::assertSame(['psr-4' => ['Phil\\WalletPasses\\' => 'src/']], $composer['autoload'] ?? null);
        self::assertDirectoryExists($directory.'/src');
    }
}
