<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Application\Pdf;

/**
 * One file a PDF document carries inside it.
 */
final readonly class PdfAttachment
{
    /**
     * @param string      $name        the name it is saved under; empty when the document does not give one, or encrypts it
     * @param string|null $description what the document says of it
     * @param int|null    $size        its size in bytes, as the document declares it
     * @param bool        $duplicate   whether another attachment bears the same name, letter case aside
     */
    public function __construct(
        public string $name,
        public ?string $description,
        public ?int $size,
        public bool $duplicate,
    ) {
    }
}
