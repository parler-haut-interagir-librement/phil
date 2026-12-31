<?php

declare(strict_types=1);

namespace Phil\WalletPasses\Google;

use DateTimeImmutable;
use Phil\WalletPasses\Color;
use Phil\WalletPasses\Exception\PassRefused;
use Phil\WalletPasses\Internal\GoogleValues;
use Phil\WalletPasses\Internal\Text;
use Phil\WalletPasses\LocalizedText;

/**
 * What the tickets of one event on one date share. The dates keep the time zone they are given in: that of the venue.
 */
final readonly class EventTicketClass
{
    /** The collection of the API it lives in. */
    public const string COLLECTION = 'eventTicketClass';

    /**
     * @param string $id         the number of the issuer, a dot, and the identifier of the event and its date: two
     *                           events of the same name need two classes
     * @param string $issuerName who gives the ticket
     */
    public function __construct(
        public string $id,
        public string $issuerName,
        public LocalizedText $eventName,
        public LocalizedText $venueName,
        public LocalizedText $venueAddress,
        public DateTimeImmutable $startsAt,
        public ?DateTimeImmutable $endsAt = null,
        public ?DateTimeImmutable $doorsOpenAt = null,
        public ?RemoteImage $logo = null,
        public ?Color $background = null,
        public Holders $holders = Holders::OnePersonAllDevices,
    ) {
        GoogleValues::id($id);
        Text::line($issuerName, 'The name of the issuer');

        // Compared in whole seconds, as they are written.
        if ($endsAt instanceof DateTimeImmutable && $endsAt->getTimestamp() <= $startsAt->getTimestamp() || $doorsOpenAt instanceof DateTimeImmutable && $doorsOpenAt > $startsAt) {
            throw PassRefused::because('The doors of an event open before it starts, and it ends after.');
        }
    }

    /**
     * @internal
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return GoogleValues::present([
            'id' => $this->id,
            'issuerName' => $this->issuerName,
            // Google asks for it at each change, of a class already approved too.
            'reviewStatus' => 'UNDER_REVIEW',
            'eventName' => GoogleValues::text($this->eventName),
            'venue' => ['name' => GoogleValues::text($this->venueName), 'address' => GoogleValues::text($this->venueAddress)],
            'dateTime' => GoogleValues::present([
                'doorsOpen' => $this->doorsOpenAt?->format(\DATE_ATOM),
                'start' => $this->startsAt->format(\DATE_ATOM),
                'end' => $this->endsAt?->format(\DATE_ATOM),
            ]),
            'logo' => $this->logo?->toArray(),
            'hexBackgroundColor' => $this->background?->toHex(),
            'multipleDevicesAndHoldersAllowedStatus' => $this->holders->value,
        ]);
    }
}
