<?php

declare(strict_types=1);

namespace Phil\AbandonedCartBundle\Application;

use DateTimeImmutable;
use Phil\AbandonedCartBundle\Domain\Consent\ConsentRecord;
use Phil\AbandonedCartBundle\Domain\Consent\ConsentSource;
use Phil\AbandonedCartBundle\Domain\Contract\ConsentLedger;
use Phil\AbandonedCartBundle\Domain\EmailAddress;

/**
 * The express consent of each address to receive a cart reminder, a commercial electronic message under CASL. An
 * address with no record has not consented: consent implied by a business relationship is never assumed, a cart left
 * without a purchase not being one the Act names. Express consent does not lapse; it holds until withdrawn.
 */
final readonly class ReminderConsents
{
    public function __construct(
        private ConsentLedger $ledger,
    ) {
    }

    /**
     * @param string $wording the request the customer agreed to, as it was shown to them
     */
    public function give(EmailAddress $address, ConsentSource $source, string $wording, DateTimeImmutable $at): void
    {
        $this->ledger->add(new ConsentRecord($address, true, $at, $source, $wording));
    }

    /**
     * Recorded every time, an unchanged consent too, so that the proof of a withdrawal survives a second click.
     *
     * @param string $wording what the customer did or said to withdraw it
     */
    public function withdraw(EmailAddress $address, ConsentSource $source, string $wording, DateTimeImmutable $at): void
    {
        $this->ledger->add(new ConsentRecord($address, false, $at, $source, $wording));
    }

    /**
     * Deletes the histories of the addresses whose consent was withdrawn before `$before`, `$limit` at most.
     *
     * @return int how many addresses lost their history
     */
    public function forgetWithdrawnBefore(DateTimeImmutable $before, int $limit): int
    {
        $addresses = $this->ledger->withdrawnBefore($before, $limit);

        foreach ($addresses as $address) {
            $this->ledger->forget($address);
        }

        return \count($addresses);
    }

    public function allows(EmailAddress $address): bool
    {
        return true === $this->ledger->latest($address)?->given;
    }

    /**
     * Every change of an address's consent, the oldest first: the proof to show.
     *
     * @return list<ConsentRecord>
     */
    public function history(EmailAddress $address): array
    {
        return $this->ledger->history($address);
    }
}
