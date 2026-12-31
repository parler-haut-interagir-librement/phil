<?php

declare(strict_types=1);

namespace Phil\ZipReader\Exception;

use RuntimeException;

/**
 * The bytes given cannot be kept in a temporary file: the server is at fault, not the archive.
 */
final class TemporaryFileFailed extends RuntimeException implements ZipReaderException
{
    public function __construct()
    {
        parent::__construct('The archive cannot be kept in a temporary file.');
    }
}
