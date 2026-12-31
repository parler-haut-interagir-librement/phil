<?php

declare(strict_types=1);

namespace Phil\WalletPasses\Tests\Unit\Fixture;

use RuntimeException;
use ZipArchive;

/**
 * Reads back a `.pkpass` file.
 */
final class Archive
{
    /**
     * @return array<string, string> the bytes of each file, by its name
     */
    public static function files(string $bytes): array
    {
        $path = tempnam(sys_get_temp_dir(), 'phil-wallet-test');

        if (false === $path) {
            throw new RuntimeException('No temporary file.');
        }

        try {
            file_put_contents($path, $bytes);
            $zip = new ZipArchive();

            if (true !== $zip->open($path)) {
                throw new RuntimeException('Not an archive.');
            }

            $files = [];

            for ($index = 0; $index < $zip->numFiles; ++$index) {
                $files[(string) $zip->getNameIndex($index)] = (string) $zip->getFromIndex($index);
            }

            $zip->close();

            return $files;
        } finally {
            unlink($path);
        }
    }
}
