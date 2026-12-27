<?php

declare(strict_types=1);

namespace Phil\CommercePosBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Phil\Money\Currency;
use Phil\Money\Money;

/**
 * A sale rung up while the register was offline, once imported: the id the register gave it, which makes a second
 * import harmless, and what re-pricing on the server found — the server's total less the register's, zero when
 * they agree, kept for review —, with the lines the stock no longer covered.
 */
#[ORM\Entity]
#[ORM\Table(name: 'phil_commerce_pos_imported_sale')]
final class ImportedSale
{
    public Money $discrepancy {
        get => Money::of($this->discrepancyMinorUnits, Currency::of($this->currencyCode));
    }

    /** @var array<string, int> the value of each reference sold beyond the stock → the units sold */
    public array $shortLines {
        get => $this->storedShortLines ?? [];
    }

    /**
     * @param array<string, int>|null $storedShortLines
     */
    private function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'id', length: 64)]
        public readonly string $id,
        #[ORM\Column(name: 'session', length: 36, options: ['fixed' => true])]
        public readonly string $session,
        #[ORM\Column(name: 'discrepancy', type: 'bigint')]
        private readonly int $discrepancyMinorUnits,
        #[ORM\Column(name: 'currency', length: 3, options: ['fixed' => true])]
        private readonly string $currencyCode,
        #[ORM\Column(name: 'rung_at', type: 'datetime_utc_immutable')]
        public readonly DateTimeImmutable $rungAt,
        #[ORM\Column(name: 'imported_at', type: 'datetime_utc_immutable')]
        public readonly DateTimeImmutable $importedAt,
        #[ORM\Column(name: 'short_lines', type: 'json', nullable: true)]
        private readonly ?array $storedShortLines,
    ) {
    }

    /**
     * @param array<string, int> $shortLines the value of each reference sold beyond the stock → the units sold
     */
    public static function of(string $id, CashSession $session, Money $discrepancy, DateTimeImmutable $rungAt, DateTimeImmutable $importedAt, array $shortLines = []): self
    {
        return new self($id, $session->id, $discrepancy->minorUnits, $discrepancy->currency->code, $rungAt, $importedAt, [] === $shortLines ? null : $shortLines);
    }

    public function agrees(): bool
    {
        return 0 === $this->discrepancyMinorUnits;
    }
}
