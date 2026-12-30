<?php

declare(strict_types=1);

namespace Phil\CommercePosBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Phil\CommercePosBundle\Domain\Exception\PosRefused;
use Phil\CommercePosBundle\Domain\Session\CashMovementKind;
use Phil\CommercePosBundle\Domain\Session\SessionState;
use Phil\CommercePosBundle\Domain\ValueObject\DrawerCount;
use Phil\CommercePosBundle\Domain\ValueObject\RegisterPerson;
use Phil\CommercePosBundle\Domain\ValueObject\TaxZoneCode;
use Phil\Ddd\Exception\InvalidValue;
use Phil\Money\Currency;
use Phil\Money\Money;
use Symfony\Component\Uid\Uuid;

/**
 * A register's shift, from the float counted at the opening to the cash counted at the close: the cash the drawer
 * should hold follows each movement, and the close tells what was over or short.
 *
 * People are named by whatever the application identifies them with: a user identifier, a staff number.
 */
#[ORM\Entity]
#[ORM\Table(name: 'phil_commerce_pos_session')]
#[ORM\Index(columns: ['register', 'state'])]
final class CashSession
{
    public Money $expected {
        get => Money::of($this->expectedMinorUnits, Currency::of($this->currencyCode));
    }

    public ?Money $counted {
        get => null === $this->countedMinorUnits ? null : Money::of($this->countedMinorUnits, Currency::of($this->currencyCode));
    }

    #[ORM\Column(name: 'expected', type: 'bigint')]
    private int $expectedMinorUnits = 0;

    #[ORM\Column(name: 'state', length: 8, enumType: SessionState::class)]
    private SessionState $state = SessionState::Open;

    #[ORM\Column(name: 'counted', type: 'bigint', nullable: true)]
    private ?int $countedMinorUnits = null;

    #[ORM\Column(name: 'closed_by', length: 255, nullable: true)]
    private ?string $closedBy = null;

    #[ORM\Column(name: 'closed_at', type: 'datetime_utc_immutable', nullable: true)]
    private ?DateTimeImmutable $closedAt = null;

    /** @var array<int, int>|null denomination in minor units => how many, when the drawer was counted that way */
    #[ORM\Column(name: 'count_detail', type: 'json', nullable: true)]
    private ?array $countDetail = null;

    #[ORM\Column(name: 'approval_required', options: ['default' => false])]
    private bool $approvalRequired = false;

    #[ORM\Column(name: 'approved_by', length: 255, nullable: true)]
    private ?string $approvedBy = null;

    #[ORM\Column(name: 'approved_at', type: 'datetime_utc_immutable', nullable: true)]
    private ?DateTimeImmutable $approvedAt = null;

    #[ORM\Version]
    #[ORM\Column(name: 'version', type: 'integer')]
    private int $version = 1;

    private function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'id', length: 36, options: ['fixed' => true])]
        public readonly string $id,
        #[ORM\Column(name: 'register', length: 32)]
        public readonly string $register,
        #[ORM\Column(name: 'currency', length: 3, options: ['fixed' => true])]
        private readonly string $currencyCode,
        #[ORM\Column(name: 'opened_by', length: 255)]
        public readonly string $openedBy,
        #[ORM\Column(name: 'opened_at', type: 'datetime_utc_immutable')]
        public readonly DateTimeImmutable $openedAt,
        #[ORM\Column(name: 'tax_included', type: 'boolean', options: ['default' => false])]
        public readonly bool $taxIncluded,
        #[ORM\Column(name: 'tax_zone', length: 64, nullable: true)]
        public readonly ?string $taxZone,
    ) {
    }

    /**
     * Opens a session on the float counted in the drawer, zero or more. A session whose prices include the taxes — a
     * day at a fair, where the price on the tag is the price paid — sells every cart of the session that way.
     *
     * The session keeps the tax zone it opens in, its own or the register's: the register may move before the sales it
     * rang up offline are imported.
     *
     * @return array{self, CashMovement}
     */
    public static function open(Register $register, string $by, Money $float, DateTimeImmutable $at, bool $taxIncluded = false, ?string $taxZone = null): array
    {
        if ($float->isNegative()) {
            throw InvalidValue::because('A float is zero or more.');
        }

        $session = new self(Uuid::v7()->toRfc4122(), $register->code, $register->currency()->code, $by, $at, $taxIncluded, TaxZoneCode::checked($taxZone) ?? $register->taxZone());

        return [$session, $session->move(CashMovementKind::Float, $float, Money::zero($float->currency), $by, $at)];
    }

    public function currency(): Currency
    {
        return Currency::of($this->currencyCode);
    }

    public function state(): SessionState
    {
        return $this->state;
    }

    public function isOpen(): bool
    {
        return SessionState::Open === $this->state;
    }

    public function closedBy(): ?string
    {
        return $this->closedBy;
    }

    public function closedAt(): ?DateTimeImmutable
    {
        return $this->closedAt;
    }

    public function version(): int
    {
        return $this->version;
    }

    /**
     * Records cash in or out; the amount is given positive, the kind tells the direction.
     *
     * @param Money $rounding for a sale or a refund, the cash counted less the payment's amount
     */
    public function move(CashMovementKind $kind, Money $amount, Money $rounding, string $by, DateTimeImmutable $at, ?string $payment = null, ?string $note = null): CashMovement
    {
        if (!$this->isOpen()) {
            throw PosRefused::sessionClosed($this->id);
        }

        RegisterPerson::checked($by);

        if ($amount->isNegative() || !$amount->currency->equals($this->currency()) || !$rounding->currency->equals($this->currency())) {
            throw InvalidValue::because(\sprintf('A cash movement of the session %s is zero or more, in %s.', $this->id, $this->currencyCode));
        }

        if (null !== $note && mb_strlen($note) > 255) {
            throw InvalidValue::because('A note on a cash movement holds at most 255 characters.');
        }

        $signed = $kind->addsCash() ? $amount : $amount->negate();
        $this->expectedMinorUnits += $signed->minorUnits;

        return CashMovement::record($this, $kind, $signed, $rounding, $by, $at, $payment, $note);
    }

    /**
     * Closes the session on the cash counted in the drawer, as one amount or note by note.
     *
     * @param int|null $approvalThreshold the difference, in minor units, beyond which the close waits for an approval;
     *                                    none when null
     */
    public function close(Money|DrawerCount $counted, string $by, DateTimeImmutable $at, ?int $approvalThreshold = null): void
    {
        if (!$this->isOpen()) {
            throw PosRefused::sessionClosed($this->id);
        }

        RegisterPerson::checked($by);
        $amount = $counted instanceof DrawerCount ? $counted->total() : $counted;

        if ($amount->isNegative() || !$amount->currency->equals($this->currency())) {
            throw InvalidValue::because(\sprintf('The cash counted in the session %s is zero or more, in %s.', $this->id, $this->currencyCode));
        }

        $this->countedMinorUnits = $amount->minorUnits;
        $this->countDetail = $counted instanceof DrawerCount ? $counted->pieces : null;
        $this->approvalRequired = null !== $approvalThreshold && abs($amount->minorUnits - $this->expectedMinorUnits) > $approvalThreshold;
        $this->closedBy = $by;
        $this->closedAt = $at;
        $this->state = SessionState::Closed;
    }

    /**
     * The drawer note by note, when it was counted that way.
     */
    public function countDetail(): ?DrawerCount
    {
        return null === $this->countDetail ? null : DrawerCount::of($this->currency(), $this->countDetail);
    }

    /**
     * Whether the close found a difference beyond its threshold that nobody has approved yet.
     */
    public function awaitsApproval(): bool
    {
        return $this->approvalRequired && null === $this->approvedBy;
    }

    public function approvedBy(): ?string
    {
        return $this->approvedBy;
    }

    public function approvedAt(): ?DateTimeImmutable
    {
        return $this->approvedAt;
    }

    /**
     * Approves the difference a close found beyond its threshold: someone other than the person who closed the
     * session, whom the application lets approve.
     */
    public function approve(string $by, DateTimeImmutable $at): void
    {
        if (!$this->awaitsApproval()) {
            throw PosRefused::nothingToApprove($this->id);
        }

        RegisterPerson::checked($by);

        if ($by === $this->closedBy) {
            throw PosRefused::approvedByCloser($this->id);
        }

        $this->approvedBy = $by;
        $this->approvedAt = $at;
    }

    /**
     * What the count found more — positive — or less — negative — than expected; `null` while open.
     */
    public function overShort(): ?Money
    {
        return $this->counted?->subtract($this->expected);
    }
}
