<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Application\Contract;

use Phil\MediaBundle\Application\MediaStorage;
use Phil\MediaBundle\Domain\Exception\InvalidMedia;

/**
 * A storage that is told the name an original was sent under, which its key no longer carries: an antivirus in front
 * of it reports `photo.php.jpg`, not `photo.bin`. Optional: the library writes an original to a storage that does not
 * implement it by its key alone.
 */
interface NamedMediaStorage extends MediaStorage
{
    /**
     * @param string $filename the name the original was sent under, as the medium keeps it
     *
     * @throws InvalidMedia when the file is refused or the storage fails
     */
    public function writeOriginal(string $key, string $contents, string $filename): void;
}
