<?php

declare(strict_types=1);

namespace Phil\Tests;

use FilesystemIterator;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * No template writes a class phil/ux-css retired for a `data-slot`: the element would show bare. The classes are those
 * of the table of its upgrade notes.
 */
#[CoversNothing]
final class RetiredKitClassesTest extends TestCase
{
    private const string PACKAGES = __DIR__.'/../packages';

    public function testNoTemplateWritesAClassTheStylesheetRetired(): void
    {
        preg_match_all('/`((?:is|has)[A-Z]\w+)` →/', (string) file_get_contents(self::PACKAGES.'/ux-css/UPGRADE.md'), $retired);
        self::assertNotSame([], $retired[1]);

        $pattern = '/\b(?:'.implode('|', $retired[1]).')\b/';
        $found = [];
        $directories = glob(self::PACKAGES.'/{*,ux-kit-bundle/*}/templates', \GLOB_ONLYDIR | \GLOB_BRACE);
        self::assertIsArray($directories);

        foreach ($directories as $directory) {
            /** @var SplFileInfo $file */
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)) as $file) {
                if (1 === preg_match($pattern, (string) file_get_contents($file->getPathname()), $class)) {
                    $found[] = substr($file->getPathname(), \strlen(self::PACKAGES) + 1).': '.$class[0];
                }
            }
        }

        self::assertSame([], $found);
    }
}
