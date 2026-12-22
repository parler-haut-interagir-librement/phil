<?php

declare(strict_types=1);

namespace Phil\Bench;

use Phil\Bench\Exception\InvalidSetting;
use Symfony\Component\Finder\Finder;

/**
 * The benchmark files of a project: every `*Bench.php` below its directories, outside of the installed packages.
 */
final class BenchmarkFiles
{
    /**
     * @param list<string> $paths directories, or files taken whatever their name
     *
     * @return list<string> real paths, each once, in a stable order
     */
    public static function in(array $paths): array
    {
        $files = [];

        foreach ($paths as $path) {
            $real = realpath($path);

            if (false === $real) {
                throw new InvalidSetting(\sprintf('No file or directory at "%s".', $path));
            }

            if (is_file($real)) {
                $files[$real] = $real;

                continue;
            }

            foreach (new Finder()->files()->in($real)->name('*Bench.php')->exclude(['vendor', 'node_modules']) as $file) {
                $files[$file->getPathname()] = $file->getPathname();
            }
        }

        sort($files, \SORT_STRING);

        return $files;
    }
}
