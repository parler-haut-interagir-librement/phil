<?php

declare(strict_types=1);

namespace Phil\WalletPasses\Google;

use DateTimeImmutable;
use Phil\WalletPasses\Barcode;
use Phil\WalletPasses\Internal\GoogleValues;
use Phil\WalletPasses\Internal\Text;
use Phil\WalletPasses\LocalizedText;

/**
 * One ticket. Google keeps all it holds on its servers, the message of the barcode included.
 */
final readonly class EventTicketObject
{
    /** The collection of the API it lives in. */
    public const string COLLECTION = 'eventTicketObject';

    /**
     * @param string|null $holderName the name of the person: absent unless the application chooses to give it to Google,
     *                                and told the person so
     */
    public function __construct(
        public string $id,
        public string $classId,
        public Barcode $barcode,
        public ObjectState $state = ObjectState::Active,
        public ?DateTimeImmutable $validFrom = null,
        public ?DateTimeImmutable $validUntil = null,
        public ?LocalizedText $ticketType = null,
        public ?string $ticketNumber = null,
        public ?string $holderName = null,
    ) {
        GoogleValues::checkClassOf($id, $classId);
        GoogleValues::interval($validFrom, $validUntil);

        if (null !== $ticketNumber) {
            Text::line($ticketNumber, 'The number of a ticket');
        }

        if (null !== $holderName) {
            Text::line($holderName, 'The name of a holder');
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
            'classId' => $this->classId,
            'state' => $this->state->value,
            'barcode' => GoogleValues::barcode($this->barcode),
            'validTimeInterval' => GoogleValues::interval($this->validFrom, $this->validUntil),
            'ticketType' => $this->ticketType instanceof LocalizedText ? GoogleValues::text($this->ticketType) : null,
            'ticketNumber' => $this->ticketNumber,
            'ticketHolderName' => $this->holderName,
        ]);
    }
}
