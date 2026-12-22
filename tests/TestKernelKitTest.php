<?php

declare(strict_types=1);

namespace Phil\Tests;

use FilesystemIterator;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * The tests draw with the UX kit of their own checkout. A path that goes through the parent directory to `phil/` names
 * the main checkout whatever the worktree the tests run in: they would then pass, or fail, on another version of the
 * kit. The Node modules of the kit's browser suite are not versioned and may still be borrowed from there.
 */
#[CoversNothing]
final class TestKernelKitTest extends TestCase
{
    public function testNoTestReadsTheKitOfAnotherCheckout(): void
    {
        $root = \dirname(__DIR__).'/';
        $directories = glob($root.'packages/*/tests', \GLOB_ONLYDIR);
        self::assertNotFalse($directories);
        $outside = [];

        foreach ($directories as $directory) {
            $files = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
                new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
                static fn (SplFileInfo $file): bool => $file->isDir() ? 'node_modules' !== $file->getFilename() : 'php' === $file->getExtension(),
            ));

            foreach ($files as $file) {
                self::assertInstanceOf(SplFileInfo::class, $file);

                if (1 === preg_match('{\.\./phil/packages/ux-kit-bundle(?!/tests/Browser/node_modules/)}', (string) file_get_contents($file->getPathname()))) {
                    $outside[] = substr($file->getPathname(), \strlen($root));
                }
            }
        }

        sort($outside);

        self::assertSame([], $outside);
    }
}
