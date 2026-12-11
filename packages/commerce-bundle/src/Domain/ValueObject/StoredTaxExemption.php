<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Domain\ValueObject;

use DateTimeImmutable;
use Phil\DddBundle\Domain\Exception\InvalidValue;
use Phil\Tax\TaxExemption;

/**
 * A `TaxExemption` as the order and the receipt keep it in a JSON column, its instants to the microsecond with their
 * offset, and read back through `TaxExemption::verified()`, which checks it again.
 *
 * @internal
 */
final readonly class StoredTaxExemption
{
    private const string FORMAT = 'Y-m-d\TH:i:s.uP';

    /**
     * @return array{number: string, codes: non-empty-list<string>, verified_at: string, valid_from: string, valid_until: string|null}
     */
    public static function toArray(TaxExemption $exemption): array
    {
        return [
            'number' => $exemption->number,
            'codes' => $exemption->codes,
            'verified_at' => $exemption->verifiedAt->format(self::FORMAT),
            'valid_from' => $exemption->validFrom->format(self::FORMAT),
            'valid_until' => $exemption->validUntil?->format(self::FORMAT),
        ];
    }

    /**
     * @param array{number: string, codes: list<string>, verified_at: string, valid_from: string, valid_until: string|null} $stored
     */
    public static function fromArray(array $stored): TaxExemption
    {
        return TaxExemption::verified(
            $stored['number'],
            $stored['codes'],
            self::instant($stored['verified_at']),
            self::instant($stored['valid_from']),
            null === $stored['valid_until'] ? null : self::instant($stored['valid_until']),
        );
    }

    private static function instant(string $stored): DateTimeImmutable
    {
        $instant = DateTimeImmutable::createFromFormat('!'.self::FORMAT, $stored);

        if (false === $instant || $instant->format(self::FORMAT) !== $stored) {
            throw InvalidValue::because(\sprintf('"%s" is not an instant a tax exemption was stored with.', $stored));
        }

        return $instant;
    }
}
