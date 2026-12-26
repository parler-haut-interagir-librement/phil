<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Infrastructure\ReceiptEmail;

use DateTimeZone;
use Phil\ReceiptEmail\Domain\ValueObject\Party;

/**
 * The registered charity that issues the tax receipts, as the tax authority has it on file.
 */
final readonly class Charity
{
    public DateTimeZone $timeZone;

    /**
     * @param list<string> $address
     * @param string       $issuedIn  the city, town or municipality where the receipts are issued
     * @param string       $signatory who signs for the charity
     * @param string       $timeZone  the time zone the day a gift was received is read in
     */
    public function __construct(
        private string $name,
        private array $address,
        public string $registrationNumber,
        public string $issuedIn,
        public string $signatory,
        string $timeZone,
    ) {
        $this->timeZone = new DateTimeZone($timeZone);
    }

    public function party(): Party
    {
        return Party::of($this->name, $this->address);
    }
}
