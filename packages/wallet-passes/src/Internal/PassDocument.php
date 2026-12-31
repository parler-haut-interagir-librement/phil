<?php

declare(strict_types=1);

namespace Phil\WalletPasses\Internal;

use DateTimeImmutable;
use Phil\WalletPasses\Apple\ApplePass;
use Phil\WalletPasses\Apple\Field;
use Phil\WalletPasses\Apple\SigningIdentity;
use Phil\WalletPasses\Barcode;
use Phil\WalletPasses\BarcodeFormat;
use Phil\WalletPasses\LocalizedText;

/**
 * The content of `pass.json`, its texts replaced by their keys.
 *
 * @internal
 */
final readonly class PassDocument
{
    public function __construct(
        private StringsTable $strings,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function of(ApplePass $pass, SigningIdentity $identity): array
    {
        return array_filter([
            'formatVersion' => 1,
            'passTypeIdentifier' => $identity->passTypeIdentifier,
            'teamIdentifier' => $identity->teamIdentifier,
            'serialNumber' => $pass->serialNumber,
            // Wallet looks this name up among the texts too.
            'organizationName' => $this->strings->key($pass->organizationName),
            'description' => $this->strings->key($pass->description),
            'logoText' => $pass->logoText instanceof LocalizedText ? $this->strings->key($pass->logoText) : null,
            'backgroundColor' => $pass->background?->toRgb(),
            'foregroundColor' => $pass->foreground?->toRgb(),
            'labelColor' => $pass->label?->toRgb(),
            'barcodes' => array_map($this->barcode(...), $pass->barcodes),
            // The systems before iOS 18 read the single date only.
            'relevantDate' => $pass->relevantFrom?->format(\DATE_ATOM),
            'relevantDates' => $this->relevantDates($pass),
            'expirationDate' => $pass->expiresAt?->format(\DATE_ATOM),
            'voided' => $pass->voided,
            'sharingProhibited' => $pass->sharingProhibited,
            'groupingIdentifier' => $pass->groupingIdentifier,
            'webServiceURL' => $pass->updates?->webServiceUrl,
            'authenticationToken' => $pass->updates?->token,
            $pass->style->value => [
                'headerFields' => array_map($this->field(...), $pass->fields->header),
                'primaryFields' => array_map($this->field(...), $pass->fields->primary),
                'secondaryFields' => array_map($this->field(...), $pass->fields->secondary),
                'auxiliaryFields' => array_map($this->field(...), $pass->fields->auxiliary),
                'backFields' => array_map($this->field(...), $pass->fields->back),
            ],
        ], static fn (mixed $value): bool => null !== $value);
    }

    /**
     * @return list<array<string, string>>|null
     */
    private function relevantDates(ApplePass $pass): ?array
    {
        if (!$pass->relevantFrom instanceof DateTimeImmutable) {
            return null;
        }

        $from = $pass->relevantFrom->format(\DATE_ATOM);

        return [$pass->relevantUntil instanceof DateTimeImmutable ? ['startDate' => $from, 'endDate' => $pass->relevantUntil->format(\DATE_ATOM)] : ['date' => $from]];
    }

    /**
     * @return array<string, string>
     */
    private function barcode(Barcode $barcode): array
    {
        return array_filter([
            'format' => match ($barcode->format) {
                BarcodeFormat::Qr => 'PKBarcodeFormatQR',
                BarcodeFormat::Pdf417 => 'PKBarcodeFormatPDF417',
                BarcodeFormat::Aztec => 'PKBarcodeFormatAztec',
                BarcodeFormat::Code128 => 'PKBarcodeFormatCode128',
            },
            'message' => $barcode->message,
            // The same bytes for an ASCII message, and the encoding every reader knows.
            'messageEncoding' => mb_check_encoding($barcode->message, 'ASCII') ? 'iso-8859-1' : 'utf-8',
            'altText' => $barcode->altText,
        ], static fn (?string $value): bool => null !== $value);
    }

    /**
     * @return array<string, bool|string>
     */
    private function field(Field $field): array
    {
        $written = ['key' => $field->key, 'label' => $this->strings->key($field->label)];

        if ($field->changeMessage instanceof LocalizedText) {
            $written['changeMessage'] = $this->strings->key($field->changeMessage);
        }

        if (!$field->value instanceof DateTimeImmutable) {
            return $written + ['value' => $this->strings->key($field->value)];
        }

        return $written + [
            'value' => $field->value->format(\DATE_ATOM),
            'dateStyle' => 'PKDateStyleMedium',
            'timeStyle' => 'PKDateStyleShort',
            // True keeps the zone written in the value: the time at the venue, wherever the phone is.
            'ignoresTimeZone' => $field->inEventTimeZone,
        ];
    }
}
