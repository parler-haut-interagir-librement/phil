<?php

declare(strict_types=1);

namespace Phil\WalletPasses\Internal;

use Closure;
use FilesystemIterator;
use Phil\WalletPasses\Exception\SigningFailed;
use Random\Randomizer;

/**
 * A directory only this process's user opens, for the files OpenSSL and `ZipArchive` need on disk, removed with all it
 * holds even when the work fails.
 *
 * @internal
 */
final class WorkDirectory
{
    /**
     * @template T
     *
     * @param Closure(string): T $work gets the path of the directory
     *
     * @return T
     *
     * @throws SigningFailed when the directory cannot be made
     */
    public static function with(?string $parent, Closure $work): mixed
    {
        $directory = ($parent ?? sys_get_temp_dir()).'/phil-wallet-'.new Randomizer()->getBytesFromString('0123456789abcdef', 32);

        if (!@mkdir($directory, 0o700)) {
            throw SigningFailed::because('No temporary directory can be made to write the pass.');
        }

        try {
            return $work($directory);
        } finally {
            foreach (array_keys(iterator_to_array(new FilesystemIterator($directory))) as $file) {
                unlink($file);
            }

            rmdir($directory);
        }
    }

    /**
     * Makes a file its owner alone reads, in the directory.
     */
    public static function write(string $path, string $content): void
    {
        if (!@touch($path) || !@chmod($path, 0o600) || \strlen($content) !== @file_put_contents($path, $content)) {
            throw SigningFailed::because('A temporary file of the pass cannot be written.');
        }
    }

    public static function read(string $path): string
    {
        $content = is_file($path) ? @file_get_contents($path) : false;

        return false === $content || '' === $content ? throw SigningFailed::because('A temporary file of the pass cannot be read.') : $content;
    }
}
