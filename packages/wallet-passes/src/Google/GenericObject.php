<?php

declare(strict_types=1);

namespace Phil\WalletPasses\Google;

use DateTimeImmutable;
use Phil\WalletPasses\Barcode;
use Phil\WalletPasses\Color;
use Phil\WalletPasses\Exception\PassRefused;
use Phil\WalletPasses\Internal\GoogleValues;
use Phil\WalletPasses\LocalizedText;

/**
 * One pass that is not an event ticket: a card, a registration. Google keeps all it holds on its servers.
 */
final readonly class GenericObject
{
    /** The collection of the API it lives in. */
    public const string COLLECTION = 'genericObject';

    /**
     * @param LocalizedText    $cardTitle who gives the pass
     * @param LocalizedText    $header    what the pass is, in large letters
     * @param list<TextModule> $texts
     */
    public function __construct(
        public string $id,
        public string $classId,
        public LocalizedText $cardTitle,
        public LocalizedText $header,
        public ?LocalizedText $subheader = null,
        public ?Barcode $barcode = null,
        public ObjectState $state = ObjectState::Active,
        public ?DateTimeImmutable $validFrom = null,
        public ?DateTimeImmutable $validUntil = null,
        public ?RemoteImage $logo = null,
        public ?Color $background = null,
        public array $texts = [],
    ) {
        GoogleValues::checkClassOf($id, $classId);
        GoogleValues::interval($validFrom, $validUntil);
        $ids = array_map(static fn (TextModule $text): string => $text->id, $texts);

        if ($ids !== array_unique($ids)) {
            throw PassRefused::because('Each text of a pass has its own identifier.');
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
            'cardTitle' => GoogleValues::text($this->cardTitle),
            'header' => GoogleValues::text($this->header),
            'subheader' => $this->subheader instanceof LocalizedText ? GoogleValues::text($this->subheader) : null,
            'barcode' => $this->barcode instanceof Barcode ? GoogleValues::barcode($this->barcode) : null,
            'validTimeInterval' => GoogleValues::interval($this->validFrom, $this->validUntil),
            'logo' => $this->logo?->toArray(),
            'hexBackgroundColor' => $this->background?->toHex(),
            'textModulesData' => [] === $this->texts ? null : array_map(static fn (TextModule $text): array => $text->toArray(), $this->texts),
        ]);
    }
}
