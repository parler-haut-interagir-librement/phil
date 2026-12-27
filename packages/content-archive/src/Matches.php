<?php

declare(strict_types=1);

namespace Phil\ContentArchive;

use Phil\ContentArchive\Exception\InvalidConfiguration;
use Phil\ContentTransfer\Exception\InvalidTransfer;
use Phil\ContentTransfer\Identifier;
use Phil\ContentTransfer\ItemRef;

/**
 * The records of the target site a person chose for items of the archive: the account of an author, the term that
 * replaces another, the page that stands for one the archive does not hold. Immutable.
 *
 * A match points to the record and never writes it, but for a root of the archive, which updates the record chosen.
 */
final readonly class Matches
{
    /**
     * @param array<string, array{ItemRef, string}> $byKey
     */
    private function __construct(
        private array $byKey,
    ) {
    }

    public static function none(): self
    {
        return new self([]);
    }

    public function with(ItemRef $ref, string $targetId): self
    {
        try {
            return new self([...$this->byKey, $ref->key() => [$ref, Identifier::id($targetId)]]);
        } catch (InvalidTransfer $invalidTransfer) {
            throw InvalidConfiguration::because($invalidTransfer->getMessage());
        }
    }

    public function targetOf(ItemRef $ref): ?string
    {
        return $this->byKey[$ref->key()][1] ?? null;
    }

    /**
     * @return list<ItemRef>
     */
    public function refs(): array
    {
        return array_values(array_map(static fn (array $match): ItemRef => $match[0], $this->byKey));
    }
}
