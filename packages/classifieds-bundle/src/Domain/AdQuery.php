<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Domain;

use Phil\ClassifiedsBundle\Domain\Exception\InvalidQuery;
use Phil\Listings\Criteria;
use Phil\Listings\Criterion;
use Phil\Listings\Exception\InvalidListing;
use Phil\Listings\Listing;
use Phil\Listings\Location;
use Phil\Money\Currency;
use Phil\Money\Money;

/**
 * What a visitor looks for. Every part is optional, and an ad meets them all.
 *
 * An area finds the ads of that area, compared without case, and those sent by mail unless `$byMail` is false. Bounds
 * on the amount find only the ads that state one in that currency: neither what is free nor what is swapped.
 */
final readonly class AdQuery
{
    public const string CATEGORY = 'category';

    public const string PRICE = 'price';

    public const string EVENT = 'event';

    public const int WORDS_LENGTH = 100;

    private const string AMOUNT = 'amount.';

    private const string FIELD = 'field.';

    /**
     * @param list<PriceKind> $prices
     * @param list<string>    $words  folded
     */
    private function __construct(
        public ?string $category,
        public Criteria $criteria,
        public array $prices,
        public ?string $area,
        public bool $byMail,
        public ?string $event,
        public array $words,
    ) {
    }

    /**
     * @param list<PriceKind> $prices any when empty
     * @param list<Criterion> $fields the wanted values of the fields of the category, named by {@see self::fieldName()}
     * @param string|null     $words  words that are all in the title or the description
     *
     * @throws InvalidQuery
     */
    public static function of(
        ?string $category = null,
        array $prices = [],
        ?Money $from = null,
        ?Money $upTo = null,
        array $fields = [],
        ?string $area = null,
        bool $byMail = true,
        ?string $event = null,
        ?string $words = null,
    ): self {
        $kinds = [];

        foreach ($prices as $price) {
            $kinds[$price->value] = $price;
        }

        try {
            $criteria = [
                ...(null === $category ? [] : [Criterion::choice(self::CATEGORY, [$category])]),
                ...([] === $kinds ? [] : [Criterion::choice(self::PRICE, array_keys($kinds))]),
                ...(null === $event ? [] : [Criterion::choice(self::EVENT, [$event])]),
                ...self::amount($from, $upTo),
                ...$fields,
            ];

            return new self(
                $category,
                Criteria::of($criteria),
                array_values($kinds),
                null === $area ? null : Location::area($area)->area,
                $byMail,
                $event,
                null === $words ? [] : self::words($words),
            );
        } catch (InvalidListing $invalidListing) {
            throw InvalidQuery::because($invalidListing->getMessage());
        }
    }

    public static function fieldName(string $field): string
    {
        return self::FIELD.$field;
    }

    public static function amountName(Currency $currency): string
    {
        return self::AMOUNT.strtolower($currency->code);
    }

    /**
     * The area as the stores compare it.
     */
    public function areaKey(): ?string
    {
        return null === $this->area ? null : PlainText::key($this->area);
    }

    public function admits(Listing $listing, Description $description): bool
    {
        return $this->admitsPlace($listing->location)
            && $listing->criteria->meets($this->criteria)
            && $this->admitsText($listing->title->value."\n".$description->value);
    }

    private function admitsPlace(Location $location): bool
    {
        return match (true) {
            null === $this->area => $this->byMail || !$location->isOnline(),
            $location->isOnline() => $this->byMail,
            default => PlainText::key((string) $location->area) === $this->areaKey(),
        };
    }

    private function admitsText(string $text): bool
    {
        if ([] === $this->words) {
            return true;
        }

        $text = PlainText::key($text);

        return array_all($this->words, static fn (string $word): bool => str_contains($text, $word));
    }

    /**
     * @return list<Criterion>
     */
    private static function amount(?Money $from, ?Money $upTo): array
    {
        $currency = $from->currency ?? $upTo?->currency;

        if (!$currency instanceof Currency) {
            return [];
        }

        if ($from instanceof Money && $upTo instanceof Money && !$from->currency->equals($upTo->currency)) {
            throw InvalidQuery::because('Both ends of a price are in the same currency.');
        }

        return [Criterion::range(self::amountName($currency), $from->minorUnits ?? 0, $upTo->minorUnits ?? Price::MAX_MINOR_UNITS)];
    }

    /**
     * @return list<string>
     */
    private static function words(string $words): array
    {
        $line = PlainText::line($words, 0, self::WORDS_LENGTH);

        if (null === $line) {
            throw InvalidQuery::because(\sprintf('A search takes at most %d characters of words.', self::WORDS_LENGTH));
        }

        return array_values(array_unique(array_filter(explode(' ', PlainText::key($line)), static fn (string $word): bool => '' !== $word)));
    }
}
