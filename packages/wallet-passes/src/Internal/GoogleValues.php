<?php

declare(strict_types=1);

namespace Phil\WalletPasses\Internal;

use DateTimeImmutable;
use Phil\WalletPasses\Barcode;
use Phil\WalletPasses\BarcodeFormat;
use Phil\WalletPasses\Exception\PassRefused;
use Phil\WalletPasses\LocalizedText;

/**
 * The values common to the classes and the objects of Google Wallet, as its API writes them.
 *
 * @internal
 */
final class GoogleValues
{
    /**
     * An identifier: the number of the issuer, a dot, and what the application chose.
     */
    public static function id(string $id): string
    {
        return 1 === preg_match('/^[0-9]{1,32}\.[A-Za-z0-9._-]{1,128}$/D', $id) ? $id : throw PassRefused::because('An identifier at Google is the number of the issuer, a dot, and 1 to 128 letters, digits, dots, hyphens or underscores.');
    }

    /**
     * Refuses an object whose class belongs to another issuer.
     */
    public static function checkClassOf(string $id, string $classId): void
    {
        if (explode('.', self::id($id))[0] !== explode('.', self::id($classId))[0]) {
            throw PassRefused::because('An object and its class have the same issuer.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    public static function text(LocalizedText $text): array
    {
        $value = static fn (string $locale): array => ['language' => $locale, 'value' => $text->in($locale)];
        $others = array_diff(array_keys($text->translations), [$text->defaultLocale]);

        return ['defaultValue' => $value($text->defaultLocale)] + ([] === $others ? [] : ['translatedValues' => array_values(array_map($value, $others))]);
    }

    /**
     * @return array<string, string>
     */
    public static function barcode(Barcode $barcode): array
    {
        return self::present([
            'type' => match ($barcode->format) {
                BarcodeFormat::Qr => 'QR_CODE',
                BarcodeFormat::Pdf417 => 'PDF_417',
                BarcodeFormat::Aztec => 'AZTEC',
                BarcodeFormat::Code128 => 'CODE_128',
            },
            'value' => $barcode->message,
            'alternateText' => $barcode->altText,
        ]);
    }

    /**
     * @return array<string, array{date: string}>|null
     */
    public static function interval(?DateTimeImmutable $from, ?DateTimeImmutable $until): ?array
    {
        // Compared in whole seconds, as they are written.
        if ($from instanceof DateTimeImmutable && $until instanceof DateTimeImmutable && $until->getTimestamp() <= $from->getTimestamp()) {
            throw PassRefused::because('A pass stops being valid after it starts to be.');
        }

        $bounds = array_map(static fn (DateTimeImmutable $bound): array => ['date' => $bound->format(\DATE_ATOM)], self::present(['start' => $from, 'end' => $until]));

        return [] === $bounds ? null : $bounds;
    }

    /**
     * The values without those that are null.
     *
     * @template T
     *
     * @param array<string, T|null> $values
     *
     * @return array<string, T>
     */
    public static function present(array $values): array
    {
        return array_filter($values, static fn (mixed $value): bool => null !== $value);
    }
}
