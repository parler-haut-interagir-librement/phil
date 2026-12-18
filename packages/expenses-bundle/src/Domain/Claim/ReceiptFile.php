<?php

declare(strict_types=1);

namespace Phil\ExpensesBundle\Domain\Claim;

use Phil\ExpensesBundle\Domain\Exception\ExpenseRefused;

/**
 * A receipt or an invoice the application stored privately, as a claim refers to it: the key of the file in the
 * application's storage, the name shown to reviewers, and its type. The bundle never reads nor serves the file.
 */
final readonly class ReceiptFile
{
    /** What a phone photographs and a supplier sends. */
    public const array MEDIA_TYPES = ['application/pdf', 'image/heic', 'image/jpeg', 'image/png', 'image/webp'];

    public function __construct(
        public string $reference,
        public string $name,
        public string $mediaType,
    ) {
        if ('' === $reference || \strlen($reference) > 255 || 1 === preg_match('/[\x00-\x1F\x7F]/', $reference)) {
            throw ExpenseRefused::invalid('receipt reference', 'it is 1 to 255 bytes without control characters');
        }

        // Shown to reviewers and offered as a download name: no path, no control or invisible character.
        if ($name !== trim($name) || mb_strlen($name) > 255 || 1 !== preg_match('/\A[^\/\\\\\p{C}]+\z/u', $name)) {
            throw ExpenseRefused::invalid('receipt name', 'it is 1 to 255 characters, trimmed, without a path, a control or an invisible character');
        }

        if (!\in_array($mediaType, self::MEDIA_TYPES, true)) {
            throw ExpenseRefused::invalid('receipt type', 'it is one of '.implode(', ', self::MEDIA_TYPES));
        }
    }
}
