<?php

declare(strict_types=1);

namespace Phil\AccountingExportBundle\Domain\ValueObject;

use DateTimeImmutable;
use Phil\AccountingExportBundle\Domain\Exception\InvalidEntry;
use Phil\Money\Money;

/**
 * An entry of the journal: a day, a reference, a narration, and postings that add up to zero in one currency. An entry
 * that does not balance is never built.
 */
final readonly class JournalEntry
{
    /**
     * @param non-empty-list<Posting> $postings
     */
    private function __construct(
        public DateTimeImmutable $date,
        public string $reference,
        public string $narration,
        public array $postings,
    ) {
    }

    /**
     * @param list<Posting> $postings two or more, none at zero
     */
    public static function of(DateTimeImmutable $date, string $reference, string $narration, array $postings): self
    {
        if (1 !== preg_match('/^[^\p{Cc}]+$/uD', $reference)) {
            throw InvalidEntry::because('The reference of an entry holds 1 character or more, without control characters.');
        }

        if (\count($postings) < 2) {
            throw InvalidEntry::because(\sprintf('The entry "%s" has two postings or more.', $reference));
        }

        $balance = Money::zero(array_first($postings)->amount->currency);

        foreach ($postings as $posting) {
            if ($posting->amount->isZero()) {
                throw InvalidEntry::because(\sprintf('The entry "%s" has no posting at zero.', $reference));
            }

            if (!$posting->amount->currency->equals($balance->currency)) {
                throw InvalidEntry::because(\sprintf('The entry "%s" is in one currency.', $reference));
            }

            $balance = $balance->add($posting->amount);
        }

        if (!$balance->isZero()) {
            throw InvalidEntry::because(\sprintf('The entry "%s" is off by %s: its debits and credits differ.', $reference, $balance->toDecimal()));
        }

        if (1 !== preg_match('/^[^\p{Cc}]{1,500}$/uD', $narration)) {
            throw InvalidEntry::because('A narration holds 1 to 500 characters, without control characters.');
        }

        return new self($date, $reference, $narration, $postings);
    }

    /**
     * The sum of the debits, which the credits equal.
     */
    public function total(): Money
    {
        $total = Money::zero(array_first($this->postings)->amount->currency);

        foreach ($this->postings as $posting) {
            if ($posting->isDebit()) {
                $total = $total->add($posting->amount);
            }
        }

        return $total;
    }
}
