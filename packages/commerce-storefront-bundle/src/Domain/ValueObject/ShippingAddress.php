<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Domain\ValueObject;

use Phil\CommerceStorefrontBundle\Domain\Exception\StorefrontRefused;

/**
 * Where an order goes: the name of the person who receives it, one or two street lines, the locality, the region and
 * the postal code as the country writes them, and the ISO 3166-1 alpha-2 code of the country. Every part is trimmed
 * and bounded; none is checked against a postal database.
 */
final readonly class ShippingAddress
{
    public const int MAX_LENGTH = 120;

    private function __construct(
        public string $name,
        public string $line1,
        public ?string $line2,
        public string $locality,
        public ?string $region,
        public ?string $postalCode,
        public string $country,
    ) {
    }

    /**
     * @throws StorefrontRefused when a required part is empty, a part is too long, or the country is not two letters
     */
    public static function of(string $name, string $line1, ?string $line2, string $locality, ?string $region, ?string $postalCode, string $country): self
    {
        $country = strtoupper(trim($country));

        // Trimmed, the country cannot end with a line break, so `$` needs no `D` to stop before one.
        if (1 !== preg_match('/^[A-Z]{2}$/', $country)) {
            throw StorefrontRefused::because('A country is its ISO 3166-1 alpha-2 code.');
        }

        return new self(
            self::required($name, 'name'),
            self::required($line1, 'line1'),
            self::optional($line2, 'line2'),
            self::required($locality, 'locality'),
            self::optional($region, 'region'),
            self::optional($postalCode, 'postal_code'),
            $country,
        );
    }

    /**
     * Reads an address back from `toArray()`.
     *
     * @param array<array-key, mixed> $data
     *
     * @throws StorefrontRefused when a part is missing or not a string
     */
    public static function fromArray(array $data): self
    {
        $text = static function (string $key) use ($data): ?string {
            $value = $data[$key] ?? null;

            return \is_string($value) ? $value : null;
        };

        return self::of(
            (string) $text('name'),
            (string) $text('line1'),
            $text('line2'),
            (string) $text('locality'),
            $text('region'),
            $text('postal_code'),
            (string) $text('country'),
        );
    }

    /**
     * @return array{name: string, line1: string, line2: string|null, locality: string, region: string|null, postal_code: string|null, country: string}
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'line1' => $this->line1,
            'line2' => $this->line2,
            'locality' => $this->locality,
            'region' => $this->region,
            'postal_code' => $this->postalCode,
            'country' => $this->country,
        ];
    }

    /**
     * The country and region together, `CA-QC`, or the country alone without a region: what a tax zone is looked up by.
     */
    public function subdivision(): string
    {
        return null === $this->region ? $this->country : $this->country.'-'.strtoupper($this->region);
    }

    private static function required(string $value, string $part): string
    {
        return self::optional($value, $part) ?? throw StorefrontRefused::because(\sprintf('An address has its "%s".', $part));
    }

    private static function optional(?string $value, string $part): ?string
    {
        $value = null === $value ? '' : trim($value);

        if (mb_strlen($value) > self::MAX_LENGTH || 1 === preg_match('/[\x00-\x1F\x7F]/', $value)) {
            throw StorefrontRefused::because(\sprintf('The "%s" of an address is one line of at most %d characters.', $part, self::MAX_LENGTH));
        }

        return '' === $value ? null : $value;
    }
}
