<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Application\Contract;

/**
 * The logos an issuer names, printed at the top of its receipts. `ConfiguredDocumentLogos` reads the files of
 * `phil_commerce.receipts.logos`; an application keeping its logos elsewhere — uploaded with a channel's settings —
 * aliases its own implementation.
 */
interface DocumentLogos
{
    /**
     * The bytes of the logo's JPEG or PNG file; `null` for a logo it does not know, which the receipt goes without.
     */
    public function logo(string $name): ?string;
}
