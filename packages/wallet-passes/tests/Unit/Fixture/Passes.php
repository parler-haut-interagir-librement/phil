<?php

declare(strict_types=1);

namespace Phil\WalletPasses\Tests\Unit\Fixture;

use DateTimeImmutable;
use Phil\WalletPasses\Apple\ApplePass;
use Phil\WalletPasses\Apple\Artwork;
use Phil\WalletPasses\Apple\Field;
use Phil\WalletPasses\Apple\Fields;
use Phil\WalletPasses\Apple\PassStyle;
use Phil\WalletPasses\Apple\UpdateAddress;
use Phil\WalletPasses\Barcode;
use Phil\WalletPasses\BarcodeFormat;
use Phil\WalletPasses\Google\EventTicketObject;
use Phil\WalletPasses\LocalizedText;

/**
 * The values most tests need.
 */
final class Passes
{
    public const string SERIAL = '0190f6a0-0000-7000-8000-000000000001';

    /** The smallest PNG: one transparent pixel. */
    private const string PIXEL = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    public static function png(): string
    {
        return base64_decode(self::PIXEL, true);
    }

    public static function text(string $english, string $french): LocalizedText
    {
        return LocalizedText::of('en', ['en' => $english, 'fr' => $french]);
    }

    public static function qr(string $message = 'ADMIT-42'): Barcode
    {
        return new Barcode(BarcodeFormat::Qr, $message);
    }

    /**
     * @param list<Field>|null $primary
     */
    public static function apple(?array $primary = null, ?UpdateAddress $updates = null, string $serial = self::SERIAL): ApplePass
    {
        return new ApplePass(
            PassStyle::EventTicket,
            $serial,
            'Example Hall',
            self::text('Ticket for the "Big Night"', "Billet de la\n« Grande nuit » 🎲"),
            [self::qr()],
            new Fields(primary: $primary ?? [Field::dateTime('starts', self::text('Starts', 'Début'), new DateTimeImmutable('2027-03-14T19:30:00-04:00'))]),
            Artwork::of(['icon.png' => self::png()]),
            updates: $updates,
        );
    }

    public static function ticket(?string $holderName = null): EventTicketObject
    {
        return new EventTicketObject('3388000000012345678.ticket-1', '3388000000012345678.event-1', self::qr(), holderName: $holderName);
    }
}
