<?php

declare(strict_types=1);

namespace Phil\CommerceStoredValueBundle\Infrastructure\Privacy;

use DateTimeInterface;
use Override;
use Phil\CommerceStoredValueBundle\Application\Contract\StoreCreditRecords;
use Phil\CommerceStoredValueBundle\Domain\Model\Instrument;
use Phil\CommerceStoredValueBundle\Domain\Model\Movement;
use Phil\CommerceStoredValueBundle\Domain\Repository\InstrumentRepository;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use Phil\PrivacyBundle\Domain\Subject\ModuleName;

/**
 * The store credits' part of an access or erasure request, the data subject being their holder: the export gives each
 * balance with its movements; the erasure replaces the holder by a random pseudonym and clears the notes, the balances
 * staying in the accounts. A gift card has no holder, and is in neither. Run twice, it reports the same.
 */
final readonly class StoreCreditPrivacy implements PersonalDataExporter, PersonalDataEraser
{
    public const string MODULE = 'commerce.store_credit';

    /** The stores the erasure reports. */
    public const string INSTRUMENT_TABLE = 'phil_commerce_stored_value_instrument';

    public const string MOVEMENT_TABLE = 'phil_commerce_stored_value_movement';

    public function __construct(
        private StoreCreditRecords $credits,
        private InstrumentRepository $instruments,
    ) {
    }

    #[Override]
    public function module(): ModuleName
    {
        return ModuleName::fromString(self::MODULE);
    }

    #[Override]
    public function export(DataSubject $subject): array
    {
        $credits = array_map(fn (Instrument $credit): array => [
            'currency' => $credit->balance->currency->code,
            'balance' => $credit->balance->toDecimal(),
            'opened_at' => $credit->openedAt->format(DateTimeInterface::ATOM),
            'active' => $credit->isActive(),
            'movements' => array_map(static fn (Movement $movement): array => [
                'kind' => $movement->kind->value,
                'amount' => $movement->amount->toDecimal(),
                'balance_after' => $movement->balanceAfter->toDecimal(),
                'occurred_at' => $movement->occurredAt->format(DateTimeInterface::ATOM),
                'order_number' => $movement->orderNumber,
                'note' => $movement->note,
            ], $this->instruments->movementsOf($credit->id)),
        ], $this->credits->storeCreditsOf($subject->value));

        return [] === $credits ? [] : ['store_credits' => $credits];
    }

    #[Override]
    public function erase(DataSubject $subject): ErasureReport
    {
        $this->credits->eraseHolder($subject->value);

        // Redacted, not anonymised: an order number leads to the person for as long as the order names them.
        return ErasureReport::of(self::MODULE, [
            self::INSTRUMENT_TABLE => ErasureEffect::Pseudonymised,
            self::MOVEMENT_TABLE => ErasureEffect::Redacted,
        ]);
    }
}
