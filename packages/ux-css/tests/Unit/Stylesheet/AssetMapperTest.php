<?php

declare(strict_types=1);

namespace Phil\UxCss\Tests\Unit\Stylesheet;

use FilesystemIterator;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Symfony\Component\AssetMapper\AssetMapperInterface;
use Symfony\Component\AssetMapper\Compiler\AssetCompilerInterface;
use Symfony\Component\AssetMapper\Compiler\CssAssetUrlCompiler;
use Symfony\Component\AssetMapper\MappedAsset;

/**
 * Each sheet of dist/ goes through `asset-map:compile` in strict mode, which stops on a path it cannot find. Its
 * compiler skips comments, except one that opens the file: an example of an import written there is followed.
 */
#[CoversNothing]
final class AssetMapperTest extends TestCase
{
    private const string DIST = __DIR__.'/../../../dist';

    #[DataProvider('sheets')]
    public function testAssetMapperCompilesTheSheetInStrictMode(string $path): void
    {
        $css = file_get_contents($path);
        self::assertIsString($css);

        // The sheets of dist/ stand alone, so no path they name can be found.
        $compiled = new CssAssetUrlCompiler(AssetCompilerInterface::MISSING_IMPORT_STRICT)
            ->compile($css, new MappedAsset(basename($path), $path), self::createStub(AssetMapperInterface::class));

        self::assertSame($css, $compiled);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function sheets(): iterable
    {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(self::DIST, FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            if ($file instanceof SplFileInfo && 'css' === $file->getExtension()) {
                yield substr($file->getPathname(), \strlen(self::DIST) + 1) => [$file->getPathname()];
            }
        }
    }
}
