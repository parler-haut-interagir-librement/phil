<?php

declare(strict_types=1);

namespace Phil\InvoicingBundle\Domain\ValueObject;

use Phil\InvoicingBundle\Domain\Exception\InvalidInvoice;

/**
 * The checks shared by the texts an invoice prints.
 *
 * @internal
 */
final readonly class Text
{
    private function __construct()
    {
    }

    /**
     * A text of one line, trimmed, of 1 to `$length` characters and without control characters: what the invoice
     * prints and what an email repeats.
     */
    public static function printable(string $value, int $length, string $what): string
    {
        $value = trim($value);

        if ('' === $value || mb_strlen($value) > $length || 1 !== preg_match('/^[^\p{Cc}]*$/u', $value)) {
            throw InvalidInvoice::because(\sprintf('%s holds 1 to %d characters, without control characters.', $what, $length));
        }

        return $value;
    }

    /**
     * An identifier of 1 to 64 visible ASCII characters, as a payment processor or another system writes it.
     */
    public static function reference(string $value, string $what): string
    {
        if (1 !== preg_match('/^[\x21-\x7E]{1,64}$/D', $value)) {
            throw InvalidInvoice::because(\sprintf('%s is 1 to 64 visible ASCII characters.', $what));
        }

        return $value;
    }
}
