<?php

declare(strict_types=1);

namespace Phil\CustomFields\Tests\Unit;

use Phil\CustomFields\Exception\CustomFieldsExceptionInterface;
use Phil\CustomFields\Internal\Node\NodeInterface;
use Phil\CustomFields\PermissionCheckerInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * The shape of the package: its namespace is autoloaded from `src/`, its interfaces are named `…Interface` and git
 * keeps only the seeds of its fuzz corpus.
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

        self::assertSame(['psr-4' => ['Phil\\CustomFields\\' => 'src/']], $autoload);
        self::assertDirectoryExists($directory.'/src');
    }

    public function testEveryInterfaceEndsWithInterface(): void
    {
        $source = \dirname(__DIR__, 2).'/src';
        $interfaces = [];

        /** @var SplFileInfo $file */
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
            $relative = substr($file->getPathname(), \strlen($source) + 1, -\strlen('.php'));
            $name = 'Phil\\CustomFields\\'.str_replace('/', '\\', $relative);

            if (interface_exists($name)) {
                $interfaces[] = $name;
            }
        }

        sort($interfaces);

        self::assertSame([CustomFieldsExceptionInterface::class, NodeInterface::class, PermissionCheckerInterface::class], $interfaces);
    }

    public function testGitKeepsOnlyTheSeedsOfTheFuzzCorpus(): void
    {
        $ignore = \dirname(__DIR__).'/Fuzz/corpus/.gitignore';
        self::assertFileExists($ignore);

        $lines = file($ignore, \FILE_IGNORE_NEW_LINES);
        self::assertIsArray($lines);

        $rules = array_values(array_filter(
            array_map(trim(...), $lines),
            static fn (string $line): bool => '' !== $line && !str_starts_with($line, '#'),
        ));

        self::assertSame(['/*/*', '!/*/seed-*'], $rules);
    }
}
