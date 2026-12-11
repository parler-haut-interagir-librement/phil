<?php

declare(strict_types=1);

namespace Phil\ExpenseSplit;

use DateTimeImmutable;
use Phil\ExpenseSplit\Exception\InvalidGroup;
use Phil\ExpenseSplit\Internal\Rules;
use Phil\Money\Money;

/**
 * A reimbursement one member says they made to another, in the currency of the group. The library records it and
 * never moves money: the members pay each other as they choose.
 */
final readonly class Settlement
{
    public const int MAX_NOTE = 200;

    private function __construct(
        public string $id,
        public string $fromId,
        public string $toId,
        public Money $amount,
        public DateTimeImmutable $at,
        public ?string $note,
    ) {
    }

    /**
     * @param ?string $note how it was paid, such as "Interac e-Transfer"
     *
     * @throws InvalidGroup when a part breaks a rule, or a member would reimburse themselves
     */
    public static function of(string $id, string $fromId, string $toId, Money $amount, DateTimeImmutable $at, ?string $note = null): self
    {
        if ($fromId === $toId) {
            throw InvalidGroup::because(\sprintf('"%s" cannot reimburse themselves', $fromId));
        }

        return new self(
            Rules::id($id, 'a settlement'),
            Rules::id($fromId, 'the member who pays'),
            Rules::id($toId, 'the member who is paid'),
            Rules::amount($amount, 'the amount of a settlement'),
            Rules::moment($at),
            null === $note ? null : Rules::text($note, 'the note of a settlement', self::MAX_NOTE),
        );
    }
}
