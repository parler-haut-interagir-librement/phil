<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Infrastructure\Money;

use Phil\ContentBundle\Domain\Capability\CapabilityText;
use Phil\ContentBundle\Domain\Exception\InvalidContent;
use Phil\DirectoryBundle\Domain\Exception\ListingRefused;
use Phil\Money\Currency;
use Phil\Money\Exception\MoneyException;
use Phil\Money\Money;

/**
 * A line of the prices of a listing: who or what it is for, its exact amount or none when it is free, and a short note.
 *
 * An amount of zero is refused rather than read as free: in many tables, it stands for a price nobody knows.
 */
final readonly class PriceLine
{
    private function __construct(
        public string $label,
        public ?Money $amount,
        public ?string $note,
    ) {
    }

    /**
     * @throws ListingRefused
     */
    public static function of(string $label, Money $amount, ?string $note = null): self
    {
        return $amount->isPositive() ? self::line($label, $amount, $note) : throw ListingRefused::because('The amount of a price is more than zero; what costs nothing is said free.');
    }

    /**
     * @throws ListingRefused
     */
    public static function free(string $label, ?string $note = null): self
    {
        return self::line($label, null, $note);
    }

    /**
     * From the array `toArray()` gives; what is `null` or `false` may be left out.
     *
     * @throws ListingRefused
     */
    public static function from(mixed $line): self
    {
        $line = \is_array($line) ? $line : throw ListingRefused::because('A price is a label, an amount with its currency or "free", and maybe a note.');
        $label = self::text($line, 'label') ?? '';
        $amount = self::text($line, 'amount');
        $currency = self::text($line, 'currency');
        $note = self::text($line, 'note');

        if (true === ($line['free'] ?? false)) {
            return null === $amount ? self::free($label, $note) : throw ListingRefused::because('A price that is free has no amount.');
        }

        if (null === $amount || null === $currency) {
            throw ListingRefused::because('A price has an amount and its currency, or is free.');
        }

        try {
            return self::of($label, Money::ofDecimal($amount, Currency::of($currency)), $note);
        } catch (MoneyException $moneyException) {
            throw ListingRefused::because($moneyException->getMessage());
        }
    }

    /**
     * @return array{label: string, free: bool, amount: string|null, currency: string|null, note: string|null}
     */
    public function toArray(): array
    {
        return [
            'label' => $this->label,
            'free' => !$this->amount instanceof Money,
            'amount' => $this->amount?->toDecimal(),
            'currency' => $this->amount?->currency->code,
            'note' => $this->note,
        ];
    }

    private static function line(string $label, ?Money $amount, ?string $note): self
    {
        $note = trim($note ?? '');

        try {
            return new self(CapabilityText::line(trim($label), 'The label of a price'), $amount, '' === $note ? null : CapabilityText::line($note, 'The note of a price'));
        } catch (InvalidContent $invalidContent) {
            throw ListingRefused::because($invalidContent->getMessage());
        }
    }

    /**
     * @param array<array-key, mixed> $line
     */
    private static function text(array $line, string $key): ?string
    {
        $value = $line[$key] ?? null;

        return null === $value || \is_string($value) ? $value : throw ListingRefused::because(\sprintf('The "%s" of a price is a text.', $key));
    }
}
