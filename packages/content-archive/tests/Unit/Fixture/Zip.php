<?php

declare(strict_types=1);

namespace Phil\ContentArchive\Tests\Unit\Fixture;

use Closure;
use RuntimeException;
use ZipArchive;

/**
 * ZIP files taken apart and put together again, as a person or an attacker would.
 */
final class Zip
{
    private function __construct()
    {
    }

    /**
     * @param array<string, string>            $files
     * @param (Closure(ZipArchive): void)|null $then
     */
    public static function pack(array $files, ?Closure $then = null): string
    {
        $path = self::path();
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        foreach ($files as $name => $bytes) {
            str_ends_with($name, '/') ? $zip->addEmptyDir($name) : $zip->addFromString($name, $bytes);
        }

        if ($then instanceof Closure) {
            $then($zip);
        }

        $zip->close();
        $bytes = (string) file_get_contents($path);
        unlink($path);

        return $bytes;
    }

    /**
     * @return array<string, string>
     */
    public static function unpack(string $bytes): array
    {
        $path = self::path();
        file_put_contents($path, $bytes);
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::RDONLY);

        $files = [];

        for ($position = 0; $position < $zip->numFiles; ++$position) {
            $files[(string) $zip->getNameIndex($position)] = (string) $zip->getFromIndex($position);
        }

        $zip->close();
        unlink($path);

        return $files;
    }

    /**
     * The archive with some of its files replaced, added, or removed when null, its manifest left as it was.
     *
     * @param array<string, string|null> $files
     */
    public static function altered(string $bytes, array $files): string
    {
        return self::pack(array_filter([...self::unpack($bytes), ...$files], is_string(...)));
    }

    /**
     * The archive with another manifest, as someone who forges one would write it.
     *
     * @param Closure(array<mixed>): array<mixed> $change
     */
    public static function forged(string $bytes, Closure $change): string
    {
        /** @var array<mixed> $manifest */
        $manifest = json_decode(self::unpack($bytes)['manifest.json'], true, 512, \JSON_THROW_ON_ERROR);

        return self::altered($bytes, ['manifest.json' => json_encode($change($manifest), \JSON_THROW_ON_ERROR)]);
    }

    /**
     * The name of the only file that starts and ends so.
     */
    public static function name(string $bytes, string $start, string $end = ''): string
    {
        $names = array_values(array_filter(array_keys(self::unpack($bytes)), static fn (string $name): bool => str_starts_with($name, $start) && str_ends_with($name, $end)));

        return 1 === \count($names) ? $names[0] : throw new RuntimeException(\sprintf('%d files start with "%s".', \count($names), $start));
    }

    private static function path(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'content-archive-test');

        return false === $path ? throw new RuntimeException('No temporary file.') : $path;
    }
}
