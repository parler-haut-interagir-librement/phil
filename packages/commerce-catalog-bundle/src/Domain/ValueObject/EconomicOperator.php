<?php

declare(strict_types=1);

namespace Phil\CommerceCatalogBundle\Domain\ValueObject;

use Phil\DddBundle\Domain\Exception\InvalidValue;

/**
 * A manufacturer, or the person responsible for a product in the European Union, as the General Product Safety
 * Regulation asks a shop to show them (EU 2023/988, art. 19): a name or trademark, a postal address, and an electronic
 * address — an email address or a page of the site — where they can be reached. Entered by hand.
 */
final readonly class EconomicOperator
{
    public const int MAX_NAME = 255;

    public const int MAX_ADDRESS = 500;

    public const int MAX_CONTACT = 255;

    public function __construct(
        public string $name,
        public string $postalAddress,
        public string $electronicAddress,
    ) {
        $this->check('name', $name, self::MAX_NAME, false);
        $this->check('postal address', $postalAddress, self::MAX_ADDRESS, true);
        $this->check('electronic address', $electronicAddress, self::MAX_CONTACT, false);

        if (1 !== preg_match('/^(?:[^@\s]+@[^@\s]+\.[^@\s]+|https:\/\/\S+)$/D', $electronicAddress)) {
            throw InvalidValue::because(\sprintf('"%s" is no electronic address: an email address or an https:// page.', $electronicAddress));
        }
    }

    /**
     * @return array{name: string, postal_address: string, electronic_address: string}
     */
    public function toArray(): array
    {
        return ['name' => $this->name, 'postal_address' => $this->postalAddress, 'electronic_address' => $this->electronicAddress];
    }

    /**
     * Reads an operator as `toArray()` wrote it; `null` for anything else.
     */
    public static function fromArray(mixed $stored): ?self
    {
        if (!\is_array($stored) || !\is_string($stored['name'] ?? null) || !\is_string($stored['postal_address'] ?? null) || !\is_string($stored['electronic_address'] ?? null)) {
            return null;
        }

        try {
            return new self($stored['name'], $stored['postal_address'], $stored['electronic_address']);
        } catch (InvalidValue) {
            return null;
        }
    }

    private function check(string $field, string $value, int $maximum, bool $lines): void
    {
        // A postal address keeps its line feeds; no field keeps another control character, nor blank edges.
        $controls = $lines ? '/[\x00-\x09\x0B-\x1F\x7F]/' : '/[\x00-\x1F\x7F]/';

        if ('' === $value || trim($value) !== $value || mb_strlen($value) > $maximum || !mb_check_encoding($value, 'UTF-8') || 1 === preg_match($controls, $value)) {
            throw InvalidValue::because(\sprintf('The %s of an economic operator takes 1 to %d characters, without control characters or blank edges.', $field, $maximum));
        }
    }
}
