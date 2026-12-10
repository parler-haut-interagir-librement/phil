<?php

declare(strict_types=1);

namespace Phil\CommercePosBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Phil\DddBundle\Domain\Exception\InvalidValue;

/**
 * A payment of the core presented on a terminal: the terminal and the session it was taken in, and the processor's
 * own reference of the request, by which the adapter cancels or refunds it. The session counts the payment once the
 * processor's notification says it was captured. A notification with a status the adapter does not know sets it aside
 * for review, until a known status settles it or someone checked it with the processor.
 */
#[ORM\Entity]
#[ORM\Table(name: 'phil_commerce_pos_terminal_payment')]
#[ORM\Index(columns: ['session', 'needs_review'])]
final class TerminalPayment
{
    #[ORM\Column(name: 'counted')]
    private bool $counted = false;

    #[ORM\Column(name: 'needs_review', options: ['default' => false])]
    private bool $needsReview = false;

    #[ORM\Column(name: 'unknown_status', length: 64, nullable: true)]
    private ?string $unknownStatus = null;

    #[ORM\Column(name: 'unknown_status_at', type: 'datetime_utc_immutable', nullable: true)]
    private ?DateTimeImmutable $unknownStatusAt = null;

    private function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'payment', length: 36, options: ['fixed' => true])]
        public readonly string $payment,
        #[ORM\Column(name: 'terminal', length: 32)]
        public readonly string $terminal,
        #[ORM\Column(name: 'session', length: 36, options: ['fixed' => true])]
        public readonly string $session,
        #[ORM\Column(name: 'processor_reference', length: 255)]
        public readonly string $processorReference,
        #[ORM\Column(name: 'presented_at', type: 'datetime_utc_immutable')]
        public readonly DateTimeImmutable $presentedAt,
    ) {
    }

    public static function of(string $payment, Terminal $terminal, CashSession $session, string $processorReference, DateTimeImmutable $at): self
    {
        if (1 !== preg_match('/^[\x21-\x7E]{1,255}$/D', $processorReference)) {
            throw InvalidValue::because("A processor's reference is 1 to 255 visible ASCII characters.");
        }

        return new self($payment, $terminal->code, $session->id, $processorReference, $at);
    }

    public function isCounted(): bool
    {
        return $this->counted;
    }

    /**
     * Marks the payment counted in its session; once only.
     *
     * @return bool whether it was counted now
     */
    public function count(): bool
    {
        if ($this->counted) {
            return false;
        }

        $this->counted = true;

        return true;
    }

    public function needsReview(): bool
    {
        return $this->needsReview;
    }

    /**
     * The last status the adapter did not know, kept once the payment is settled.
     */
    public function unknownStatus(): ?string
    {
        return $this->unknownStatus;
    }

    public function unknownStatusAt(): ?DateTimeImmutable
    {
        return $this->unknownStatusAt;
    }

    /**
     * Sets the payment aside for review on a status the adapter does not know; a replay of the same status keeps the
     * moment it first came.
     */
    public function flagUnknownStatus(string $status, DateTimeImmutable $at): void
    {
        if ($this->needsReview && $status === $this->unknownStatus) {
            return;
        }

        $this->needsReview = true;
        $this->unknownStatus = $status;
        $this->unknownStatusAt = $at;
    }

    /**
     * Takes the payment off the review list: a known status settled it, or someone checked it with the processor.
     */
    public function resolveReview(): void
    {
        $this->needsReview = false;
    }
}
