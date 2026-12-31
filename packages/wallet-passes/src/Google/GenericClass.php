<?php

declare(strict_types=1);

namespace Phil\WalletPasses\Google;

use Phil\WalletPasses\Internal\GoogleValues;

/**
 * What generic passes of one kind share: the cards of a club, say. All they show is on each `GenericObject`.
 */
final readonly class GenericClass
{
    /** The collection of the API it lives in. */
    public const string COLLECTION = 'genericClass';

    public function __construct(
        public string $id,
        public Holders $holders = Holders::OnePersonAllDevices,
    ) {
        GoogleValues::id($id);
    }

    /**
     * @internal
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return ['id' => $this->id, 'multipleDevicesAndHoldersAllowedStatus' => $this->holders->value];
    }
}
