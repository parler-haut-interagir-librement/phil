<?php

declare(strict_types=1);

namespace Phil\WalletPasses;

use Phil\WalletPasses\Exception\PassRefused;
use Phil\WalletPasses\Internal\Text;

/**
 * A code the phone draws: what a reader gets, and the text shown under the drawing for whoever types it or hears it.
 */
final readonly class Barcode
{
    public const int MAX_BYTES = 512;

    public ?string $altText;

    public function __construct(
        public BarcodeFormat $format,
        public string $message,
        ?string $altText = null,
    ) {
        if ('' === $message || \strlen($message) > self::MAX_BYTES || !mb_check_encoding($message, 'UTF-8')) {
            throw PassRefused::because(\sprintf('The message of a barcode is UTF-8 text of 1 to %d bytes.', self::MAX_BYTES));
        }

        $this->altText = null === $altText ? null : Text::line($altText, 'The text under a barcode');
    }
}
