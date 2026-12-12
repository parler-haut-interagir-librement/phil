<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Domain\ValueObject;

use Phil\DddBundle\Domain\Exception\InvalidValue;

/**
 * Who issues a receipt, as the receipt must show it: a name, an address, how to reach it (a telephone, an email, a
 * website), the registration number of each tax it collects (`GST` → `123456789 RT0001`), and the logo printed at the
 * top, named as the application's `DocumentLogos` knows it. A receipt keeps its issuer as it was when issued.
 */
final readonly class Issuer
{
    /**
     * @param list<string>          $address    the lines of the address, in the order they are printed
     * @param array<string, string> $taxNumbers rate code → registration number
     * @param list<string>          $contact    the lines that reach the issuer, printed under its address
     */
    private function __construct(
        public string $name,
        public array $address,
        public array $taxNumbers,
        public array $contact,
        public ?string $logo,
    ) {
    }

    /**
     * @param list<string>          $address
     * @param array<string, string> $taxNumbers
     * @param list<string>          $contact
     * @param string|null           $logo       1 to 64 visible ASCII characters
     */
    public static function of(string $name, array $address = [], array $taxNumbers = [], array $contact = [], ?string $logo = null): self
    {
        if ('' === trim($name)) {
            throw InvalidValue::because('An issuer has a name, which the receipt shows.');
        }

        foreach ([...$address, ...$taxNumbers, ...$contact] as $text) {
            if ('' === trim($text)) {
                throw InvalidValue::because('An address line, a contact line or a registration number is never blank.');
            }
        }

        if (null !== $logo && 1 !== preg_match('/^[\x21-\x7E]{1,64}$/D', $logo)) {
            throw InvalidValue::because(\sprintf('"%s" is not a logo name: 1 to 64 visible ASCII characters.', $logo));
        }

        return new self($name, $address, $taxNumbers, $contact, $logo);
    }

    /**
     * @return array{name: string, address: list<string>, tax_numbers: array<string, string>, contact: list<string>, logo: string|null}
     */
    public function toArray(): array
    {
        return ['name' => $this->name, 'address' => $this->address, 'tax_numbers' => $this->taxNumbers, 'contact' => $this->contact, 'logo' => $this->logo];
    }

    /**
     * Reads an issuer stored before it had its contact lines and logo too: without them.
     *
     * @param array{name: string, address: list<string>, tax_numbers: array<string, string>, contact?: list<string>, logo?: string|null} $stored
     */
    public static function fromArray(array $stored): self
    {
        return self::of($stored['name'], $stored['address'], $stored['tax_numbers'], $stored['contact'] ?? [], $stored['logo'] ?? null);
    }
}
