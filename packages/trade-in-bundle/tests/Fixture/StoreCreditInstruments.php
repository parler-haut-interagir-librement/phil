<?php

declare(strict_types=1);

namespace Phil\TradeInBundle\Tests\Fixture;

use LogicException;
use Override;
use Phil\CommerceStoredValueBundle\Domain\Model\Instrument;
use Phil\CommerceStoredValueBundle\Domain\Model\Movement;
use Phil\CommerceStoredValueBundle\Domain\Repository\InstrumentRepository;

/**
 * Store credits and their movements in memory: what StoreCredits reads and writes, and nothing else.
 */
final class StoreCreditInstruments implements InstrumentRepository
{
    /** @var list<Instrument> */
    public array $instruments = [];

    /** @var list<Movement> */
    public array $movements = [];

    #[Override]
    public function findStoreCredit(string $holder, string $currency): ?Instrument
    {
        return array_find($this->instruments, static fn (Instrument $instrument): bool => $instrument->holder === $holder && $instrument->balance->currency->code === $currency);
    }

    #[Override]
    public function addInstrument(Instrument $instrument): void
    {
        $this->instruments[] = $instrument;
    }

    #[Override]
    public function addMovement(Movement $movement): void
    {
        $this->movements[] = $movement;
    }

    #[Override]
    public function movementUnderKey(string $instrument, string $idempotencyKey): ?Movement
    {
        return array_find($this->movements, static fn (Movement $movement): bool => $movement->idempotencyKey === $idempotencyKey);
    }

    #[Override]
    public function findInstrument(string $id): never
    {
        throw new LogicException('Not read by store credits.');
    }

    #[Override]
    public function findByCodeHash(string $codeHash): never
    {
        throw new LogicException('Not read by store credits.');
    }

    #[Override]
    public function addIssuedCards(array $cards): never
    {
        throw new LogicException('Not read by store credits.');
    }

    #[Override]
    public function redemptionOf(string $payment): never
    {
        throw new LogicException('Not read by store credits.');
    }

    #[Override]
    public function issuedFor(string $orderNumber): never
    {
        throw new LogicException('Not read by store credits.');
    }

    #[Override]
    public function cardsIssuedFor(string $orderNumber): never
    {
        throw new LogicException('Not read by store credits.');
    }

    #[Override]
    public function movementsOf(string $instrument): never
    {
        throw new LogicException('Not read by store credits.');
    }
}
