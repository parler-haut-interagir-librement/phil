<?php

declare(strict_types=1);

namespace Phil\Tests;

use RuntimeException;

/**
 * The temporary directory of a run of the tests, `/tmp/<checkout>-<crc32b of its path>`, and one per ParaTest process
 * beside it, `-<TEST_TOKEN>`. They are emptied when the last run of the checkout ends, failed or not.
 *
 * A run that is killed empties nothing. Every run therefore holds a shared lock on `<directory>.lock`, which the system
 * releases with the process: the next run of the checkout that finds nobody there removes what the killed one left. The
 * lock file names its checkout, so that any run also removes the directories of a checkout that no longer exists.
 *
 * The bootstrap loads this file before the autoloader, and before the first call of sys_get_temp_dir().
 */
final class RunDirectory
{
    /** The variable the processes a run starts inherit: they work in its directories, and leave their removal to it. */
    public const string RUN_VARIABLE = 'TESTS_RUN_DIRECTORY';

    public static function open(string $root, string $token, string $parent = '/tmp'): string
    {
        $base = self::base($root, $parent);

        if (getenv(self::RUN_VARIABLE) !== $base) {
            self::removeVanishedCheckouts($parent);
            self::hold($root, $base);
            putenv(self::RUN_VARIABLE.'='.$base); // @phpstan-ignore phil.processState (the bootstrap of the test runs, not a worker: read by the processes a test starts)
        }

        $directory = $base.('' === $token ? '' : '-'.$token);

        if (!is_dir($directory) && !@mkdir($directory, recursive: true) && !is_dir($directory)) {
            throw new RuntimeException(\sprintf('The temporary directory "%s" cannot be created.', $directory));
        }

        return $directory;
    }

    private static function base(string $root, string $parent): string
    {
        return $parent.'/'.basename($root).'-'.hash('crc32b', $root);
    }

    private static function hold(string $root, string $base): void
    {
        // e: a server a test leaves behind must not keep the lock.
        $lock = fopen($base.'.lock', 'c+e');

        if (false === $lock) {
            throw new RuntimeException(\sprintf('The lock "%s.lock" cannot be opened.', $base));
        }

        if (flock($lock, \LOCK_EX | \LOCK_NB)) {
            self::removeDirectories($base);
            ftruncate($lock, 0);
            fwrite($lock, $root);
            fflush($lock);
        }

        flock($lock, \LOCK_SH);
        $process = getmypid();

        // Registered again from the shutdown, to come after the functions the tests registered. A process forked by a
        // test inherits both the function and the lock, but the run is not over when it ends.
        register_shutdown_function(static function () use ($lock, $base, $process): void { // @phpstan-ignore phil.processState (the end of the run is the end of this process, not of a request)
            register_shutdown_function(static function () use ($lock, $base, $process): void { // @phpstan-ignore phil.processState (the same)
                if (getmypid() === $process && flock($lock, \LOCK_EX | \LOCK_NB)) {
                    self::removeDirectories($base);
                }
            });
        });
    }

    private static function removeVanishedCheckouts(string $parent): void
    {
        foreach (self::glob($parent.'/*-????????.lock') as $file) {
            $lock = is_link($file) || !is_file($file) ? false : @fopen($file, 'r');

            if (false === $lock) {
                continue;
            }

            $root = (string) stream_get_contents($lock);

            if (str_starts_with($root, '/') && self::base($root, $parent).'.lock' === $file && !file_exists($root) && flock($lock, \LOCK_EX | \LOCK_NB)) {
                self::removeDirectories(substr($file, 0, -\strlen('.lock')));
                @unlink($file);
            }

            fclose($lock);
        }
    }

    private static function removeDirectories(string $base): void
    {
        foreach ([$base, ...self::glob($base.'-*')] as $directory) {
            if (1 === preg_match('~^(?:-\d+)?$~D', substr($directory, \strlen($base))) && is_dir($directory) && !is_link($directory)) {
                self::remove($directory);
            }
        }
    }

    /**
     * What cannot be removed stays: the next run tries again, and the outcome of the tests does not depend on it.
     */
    private static function remove(string $directory): void
    {
        // Some tests take the permissions of a directory away.
        @chmod($directory, 0o700);
        $names = @scandir($directory);

        foreach (array_diff(false === $names ? [] : $names, ['.', '..']) as $name) {
            $path = $directory.'/'.$name;
            is_dir($path) && !is_link($path) ? self::remove($path) : @unlink($path);
        }

        @rmdir($directory);
    }

    /**
     * @return list<string>
     */
    private static function glob(string $pattern): array
    {
        $paths = glob($pattern);

        return false === $paths ? [] : $paths;
    }
}
