<?php

declare(strict_types=1);

namespace Phil\Backup\Tests\Unit\Fixture;

use PHPUnit\Framework\Assert;

/**
 * A directory of its own in the system's temporary directory, removed with everything in it.
 */
final class Files
{
    public static function directory(): string
    {
        $directory = sys_get_temp_dir().'/phil-backup-'.bin2hex(random_bytes(6));
        mkdir($directory);

        return (string) realpath($directory);
    }

    /**
     * A listening socket, or the test skipped where a sandbox forbids listening.
     *
     * @return resource
     */
    public static function listen(string $address): mixed
    {
        $server = @stream_socket_server($address, $code, $message);

        if (false === $server) {
            Assert::markTestSkipped(\sprintf('No socket can listen at %s here (%s).', $address, $message));
        }

        return $server;
    }

    /**
     * @return list<string>
     */
    public static function glob(string $pattern): array
    {
        $files = glob($pattern);

        return false === $files ? [] : $files;
    }

    /**
     * The names in the directory, hidden ones too, sorted.
     *
     * @return list<string>
     */
    public static function entries(string $directory): array
    {
        $entries = scandir($directory);

        return array_values(array_diff(false === $entries ? [] : $entries, ['.', '..']));
    }

    public static function remove(string $path): void
    {
        if (is_dir($path) && !is_link($path)) {
            chmod($path, 0o700);
            $entries = scandir($path);

            foreach (false === $entries ? [] : $entries as $entry) {
                if ('.' !== $entry && '..' !== $entry) {
                    self::remove($path.'/'.$entry);
                }
            }

            rmdir($path);
        } elseif (file_exists($path) || is_link($path)) {
            unlink($path);
        }
    }
}
