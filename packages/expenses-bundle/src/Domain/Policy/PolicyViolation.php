<?php

declare(strict_types=1);

namespace Phil\ExpensesBundle\Domain\Policy;

/**
 * One thing a claim breaks of the policy, on one of its lines or on the whole claim.
 */
final readonly class PolicyViolation
{
    public function __construct(
        public ViolationKind $kind,
        public ?int $line = null,
    ) {
    }

    public function describe(): string
    {
        return match ($this->kind) {
            ViolationKind::NoLines => 'it has no line',
            ViolationKind::UnknownCategory => \sprintf('the category of line %s is not in the policy', $this->line),
            ViolationKind::MissingReceipt => \sprintf('line %s needs a receipt', $this->line),
            ViolationKind::AboveLimit => \sprintf('line %s is above the limit of its category', $this->line),
            ViolationKind::NoInvoice => 'the invoice is not attached',
        };
    }
}
