<?php

declare(strict_types=1);

namespace Phil\InvoicingBundle\Domain\ValueObject;

use Phil\InvoicingBundle\Domain\Exception\InvalidInvoice;

/**
 * Who an invoice is addressed to, copied onto it when it is drafted: a later change of name or address never reaches
 * an invoice already written. The reference is the application's own identifier of the customer.
 */
final readonly class Customer
{
    /**
     * @param list<string> $address
     */
    private function __construct(
        public string $reference,
        public string $name,
        public ?string $email,
        public array $address,
    ) {
    }

    /**
     * @param list<string> $address up to 6 lines, as the invoice prints them
     */
    public static function of(string $reference, string $name, ?string $email = null, array $address = []): self
    {
        // FILTER_VALIDATE_EMAIL also refuses an address above 254 characters, the limit of RFC 5321.
        if (null !== $email && false === filter_var($email, \FILTER_VALIDATE_EMAIL)) {
            throw InvalidInvoice::because(\sprintf('"%s" is not an email address.', $email));
        }

        if (\count($address) > 6) {
            throw InvalidInvoice::because('An address holds up to 6 lines.');
        }

        return new self(
            Text::reference($reference, 'A customer reference'),
            Text::printable($name, 200, 'A customer name'),
            $email,
            array_map(static fn (string $line): string => Text::printable($line, 200, 'An address line'), $address),
        );
    }

    public function withoutEmail(): self
    {
        return new self($this->reference, $this->name, null, $this->address);
    }
}
