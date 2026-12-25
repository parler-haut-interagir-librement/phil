<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Domain;

use Phil\Listings\Criteria;
use Phil\Listings\Criterion;
use Phil\Listings\Exception\InvalidListing;
use Phil\Money\Money;

/**
 * What an ad says beyond its phil/listings listing: its category and the fields of that category, its text, its price,
 * and the event where it changes hands.
 *
 * The value of a field is the keys of the choices made, a whole number, or yes or no. Whether the category takes them
 * is {@see Category\Categories::check()}'s to say.
 */
final readonly class AdDetails
{
    /**
     * @param array<string, list<string>|int|bool> $fields by the key of the field
     * @param list<string>                         $places the keys of the public places where it may change hands
     */
    private function __construct(
        public string $category,
        public Description $description,
        public Price $price,
        public array $fields,
        public ?EventHandover $handover,
        public array $places,
    ) {
    }

    /**
     * @param array<string, list<string>|int|bool> $fields by the key of the field
     * @param list<string>                         $places the keys of the public places where it may change hands
     */
    public static function of(string $category, Description $description, Price $price, array $fields = [], ?EventHandover $handover = null, array $places = []): self
    {
        ksort($fields);

        return new self($category, $description, $price, $fields, $handover, $places);
    }

    /**
     * What a search meets: the category, the kind of price and the amount in its currency, the event, and each field.
     *
     * @throws InvalidListing when the category or a field is no criterion phil/listings takes
     */
    public function criteria(): Criteria
    {
        $criteria = [
            Criterion::choice(AdQuery::CATEGORY, [$this->category]),
            Criterion::choice(AdQuery::PRICE, [$this->price->kind->value]),
        ];

        if ($this->price->amount instanceof Money) {
            $criteria[] = Criterion::range(AdQuery::amountName($this->price->amount->currency), $this->price->amount->minorUnits, $this->price->amount->minorUnits);
        }

        if ($this->handover instanceof EventHandover) {
            $criteria[] = Criterion::choice(AdQuery::EVENT, [$this->handover->eventId]);
        }

        foreach ($this->fields as $key => $value) {
            $name = AdQuery::fieldName($key);
            $criteria[] = match (true) {
                \is_bool($value) => Criterion::flag($name, $value),
                \is_int($value) => Criterion::range($name, $value, $value),
                default => Criterion::choice($name, $value),
            };
        }

        return Criteria::of($criteria);
    }
}
