<?php

declare(strict_types=1);

namespace Phil\PressKitBundle\Application;

/**
 * What is known of a medium without reading its file: its size, and what a journalist must write beside it.
 */
final readonly class KitMedium
{
    /** The license of a medium nobody may use without asking, as phil/media-bundle writes it. */
    public const string ALL_RIGHTS_RESERVED = 'all-rights-reserved';

    /**
     * @param int         $bytes   the size of the file, or that of its original when it is served converted
     * @param string|null $license an SPDX identifier, such as `CC-BY-4.0`, or ALL_RIGHTS_RESERVED
     */
    public function __construct(
        public int $bytes,
        public ?string $credit = null,
        public ?string $license = null,
    ) {
    }
}
