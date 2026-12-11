<?php

declare(strict_types=1);

namespace Phil\TradeInBundle\Domain\ValueObject;

use DateTimeImmutable;

/**
 * The seller as the shop checked them on a piece of identification, for the purchase register some laws on second-hand
 * dealers require. Keep of the document what the law asks and no more: its kind and the part of its number required.
 */
final readonly class SellerIdentity
{
    private function __construct(
        public string $name,
        public string $documentKind,
        public string $documentNumber,
        public string $checkedBy,
        public DateTimeImmutable $checkedAt,
    ) {
    }

    public static function of(string $name, string $documentKind, string $documentNumber, string $checkedBy, DateTimeImmutable $checkedAt): self
    {
        return new self(
            Text::printable($name, 120, "The seller's name"),
            Text::printable($documentKind, 40, 'The kind of an identity document'),
            Text::printable($documentNumber, 64, 'The number of an identity document'),
            Text::reference($checkedBy, 'Who checked the identity'),
            $checkedAt,
        );
    }
}
