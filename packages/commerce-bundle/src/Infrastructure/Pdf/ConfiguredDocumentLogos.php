<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Infrastructure\Pdf;

use Override;
use Phil\CommerceBundle\Application\Contract\DocumentLogos;
use RuntimeException;

/**
 * The logos of `phil_commerce.receipts.logos`, each a JPEG or PNG file read when a receipt is printed.
 */
final readonly class ConfiguredDocumentLogos implements DocumentLogos
{
    /**
     * @param array<string, string> $files logo name → path of its file
     */
    public function __construct(
        private array $files = [],
    ) {
    }

    /**
     * @throws RuntimeException when the file of a configured logo cannot be read: a receipt never silently loses it
     */
    #[Override]
    public function logo(string $name): ?string
    {
        if (!isset($this->files[$name])) {
            return null;
        }

        $path = $this->files[$name];
        $bytes = is_file($path) && is_readable($path) ? file_get_contents($path) : false;

        return false === $bytes ? throw new RuntimeException(\sprintf('The file "%s" of the logo "%s" cannot be read.', $path, $name)) : $bytes;
    }
}
