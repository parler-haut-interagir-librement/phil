<?php

declare(strict_types=1);

namespace Phil\PressKitBundle\Tests\Unit\Fixture;

/**
 * The files the bundle writes for the time of an archive.
 */
trait TemporaryFiles
{
    /**
     * @param list<string> $before
     */
    private static function assertNoTemporaryFileSince(array $before): void
    {
        $left = array_diff(self::temporaryFiles(), $before);

        // Another process running these tests removes its own files soon.
        for ($try = 0; $try < 100 && [] !== $left; ++$try) {
            usleep(20_000);
            $left = array_intersect($left, self::temporaryFiles());
        }

        self::assertSame([], $left);
    }

    /**
     * @return list<string>
     */
    private static function temporaryFiles(): array
    {
        $files = glob(sys_get_temp_dir().'/phil-press-kit-*');

        return array_values(array_filter(false === $files ? [] : $files, static fn (string $file): bool => !str_contains($file, 'phil-press-kit-test-')));
    }
}
