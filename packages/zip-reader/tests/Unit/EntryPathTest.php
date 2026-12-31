<?php

declare(strict_types=1);

namespace Phil\ZipReader\Tests\Unit;

use Phil\ZipReader\EntryPath;
use Phil\ZipReader\Exception\ArchiveProblem;
use Phil\ZipReader\Exception\ArchiveRefused;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(EntryPath::class)]
final class EntryPathTest extends TestCase
{
    #[DataProvider('safePaths')]
    public function testASafePathIsGivenBack(string $path): void
    {
        self::assertTrue(EntryPath::isSafe($path));
        self::assertSame($path, EntryPath::check($path));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function safePaths(): iterable
    {
        yield 'file' => ['manifest.json'];
        yield 'folders' => ['a/b/c.html'];
        yield 'accents and spaces' => ['Été à la mer/île.webp'];
        yield 'dots in a name' => ['a..b/...'];
        yield 'longest' => [str_repeat('a', EntryPath::MAX_BYTES)];
        yield 'deepest' => [implode('/', array_fill(0, EntryPath::MAX_SEGMENTS, 'a'))];
    }

    #[DataProvider('unsafePaths')]
    public function testAnUnsafePathIsRefused(string $path): void
    {
        self::assertFalse(EntryPath::isSafe($path));

        try {
            EntryPath::check($path);
            self::fail('The path is accepted.');
        } catch (ArchiveRefused $archiveRefused) {
            self::assertSame(ArchiveProblem::UnsafePath, $archiveRefused->reason);
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unsafePaths(): iterable
    {
        yield 'empty' => [''];
        yield 'absolute' => ['/etc/passwd'];
        yield 'parent' => ['../a'];
        yield 'nested parent' => ['a/../../b'];
        yield 'current' => ['./a'];
        yield 'empty segment' => ['a//b'];
        yield 'trailing slash' => ['a/'];
        yield 'backslash' => ['..\\a'];
        yield 'drive' => ['C:/a'];
        yield 'null byte' => ["a\0.php"];
        yield 'line break' => ["a\n"];
        yield 'delete character' => ["a\x7F"];
        yield 'not UTF-8' => ["\xFF"];
        yield 'too long' => [str_repeat('a', EntryPath::MAX_BYTES + 1)];
        yield 'too deep' => [implode('/', array_fill(0, EntryPath::MAX_SEGMENTS + 1, 'a'))];
    }

    public function testTheFilesASystemAddsAreKnown(): void
    {
        foreach (['__MACOSX/._a.txt', 'folder/__MACOSX/a', '.DS_Store', 'a/.DS_Store', 'a/Thumbs.db', 'Desktop.ini'] as $path) {
            self::assertTrue(EntryPath::isSystemFile($path), $path);
        }

        foreach (['a.txt', 'my.DS_Store', '.DS_Store/a', '__MACOSX', "Thumbs.db\n"] as $path) {
            self::assertFalse(EntryPath::isSystemFile($path), $path);
        }
    }
}
