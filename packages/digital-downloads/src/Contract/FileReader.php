<?php

declare(strict_types=1);

namespace Phil\DigitalDownloads\Contract;

use RuntimeException;

/**
 * Reads the bytes the application keeps under a storage key, for those that are stamped before they are served.
 */
interface FileReader
{
    /**
     * @throws RuntimeException when the storage has no bytes under the key
     */
    public function read(string $key): string;
}
