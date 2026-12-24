<?php

declare(strict_types=1);

namespace Phil\PressKitBundle\Application\Contract;

use Phil\PressKitBundle\Application\KitFile;
use Phil\PressKitBundle\Application\KitMedium;

/**
 * The files of the media a kit names, as the public is served them.
 */
interface KitFiles
{
    /**
     * The file of this medium, or null when the medium is gone.
     */
    public function file(string $medium): ?KitFile;

    /**
     * What is known of this medium, its file left unread; null when the medium is gone.
     */
    public function describe(string $medium): ?KitMedium;
}
