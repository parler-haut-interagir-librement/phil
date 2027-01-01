<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Integration\Privacy;

use DateTimeInterface;
use Override;
use Phil\EquipmentRental\HandedPiece;
use Phil\EquipmentRental\Rental;
use Phil\EquipmentRental\RentedLine;
use Phil\EquipmentRental\ReturnedPiece;
use Phil\EquipmentRentalBundle\Application\Contract\RentalDirectory;
use Phil\EquipmentRentalBundle\Application\HolderErasure;
use Phil\EquipmentRentalBundle\Infrastructure\Dbal\RentalTables;
use Phil\Money\Money;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use Phil\PrivacyBundle\Domain\Subject\ModuleName;
use Phil\StockroomBundle\Infrastructure\Dbal\StockroomTables;

/**
 * A renter's rentals in an access or erasure request, the data subject being the holder of the rentals.
 *
 * The export leaves out the reference of the payment provider. The erasure waits for the rentals out or not settled, and
 * the report says so. The notes also written to the journal of the stockroom stay there: it has no way to forget them.
 */
final readonly class RentalPrivacy implements PersonalDataExporter, PersonalDataEraser
{
    public const string MODULE = 'equipment_rental';

    /** The rentals read at once. */
    private const int BATCH = 500;

    public function __construct(
        private RentalDirectory $directory,
        private HolderErasure $erasure,
        private RentalTables $tables,
        private StockroomTables $stock,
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
        if (HolderErasure::ERASED === $subject->value) {
            return [];
        }

        $exported = [];

        do {
            $rentals = $this->directory->ofHolder($subject->value, self::BATCH, \count($exported));
            array_push($exported, ...array_map($this->rental(...), $rentals));
        } while (self::BATCH === \count($rentals));

        return [] === $exported ? [] : ['rentals' => $exported];
    }

    #[Override]
    public function erase(DataSubject $subject): ErasureReport
    {
        $kept = $this->erasure->erase($subject->value)->waiting > 0 ? ErasureEffect::Survives : ErasureEffect::Redacted;

        return ErasureReport::of(self::MODULE, [
            $this->tables->rentals.'.holder' => $kept,
            $this->tables->rentals.'.reference' => $kept,
            $this->tables->rentals.'.deposit_reference' => $kept,
            $this->tables->handed.'.note' => $kept,
            $this->tables->handed.'.photos' => $kept,
            $this->tables->returned.'.note' => $kept,
            $this->tables->returned.'.photos' => $kept,
            $this->stock->movements.'.note' => ErasureEffect::Survives,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function rental(Rental $rental): array
    {
        return [
            'rental' => $rental->id,
            'status' => $rental->status->value,
            'starts_at' => $rental->interval->start->format(DateTimeInterface::ATOM),
            'ends_at' => $rental->interval->end->format(DateTimeInterface::ATOM),
            'created_at' => $rental->createdAt->format(DateTimeInterface::ATOM),
            'handed_over_at' => $rental->handedOverAt?->format(DateTimeInterface::ATOM),
            'closed_at' => $rental->closedAt?->format(DateTimeInterface::ATOM),
            'reference' => $rental->reference,
            'equipments' => array_map(static fn (RentedLine $line): array => ['equipment' => $line->equipment, 'quantity' => $line->quantity], $rental->lines),
            'handed_over' => array_map(self::piece(...), $rental->handed),
            'returned' => array_map(static fn (ReturnedPiece $piece): array => self::piece($piece) + [
                'condition' => $piece->condition->value,
                'returned_at' => $piece->at->format(DateTimeInterface::ATOM),
            ], $rental->returned),
            'deposit' => $this->amount($rental->deposit()),
            'late_fee' => $this->amount($rental->settlement?->lateFee),
            'damages' => $this->amount($rental->settlement?->damages),
            'charged' => $this->amount($rental->settlement?->charged),
            'due' => $this->amount($rental->settlement?->due),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function piece(HandedPiece|ReturnedPiece $piece): array
    {
        return ['equipment' => $piece->equipment, 'item' => $piece->item, 'quantity' => $piece->quantity, 'note' => $piece->evidence->note, 'photos' => $piece->evidence->photos];
    }

    /**
     * @return ?array{amount: string, currency: string}
     */
    private function amount(?Money $money): ?array
    {
        return $money instanceof Money ? ['amount' => $money->toDecimal(), 'currency' => $money->currency->code] : null;
    }
}
