<?php

declare(strict_types=1);

namespace Phil\ZipReader\Exception;

use LogicException;

/**
 * The archive is read after `close()`: a mistake of the calling code, not of the archive.
 */
final class ArchiveClosed extends LogicException implements ZipReaderException
{
    public function __construct()
    {
        parent::__construct('The archive is closed.');
    }
}
