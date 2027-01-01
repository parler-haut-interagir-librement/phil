<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Application;

use Phil\Contact\ContactCard;
use Phil\ContentBundle\Domain\ValueObject\ContentReference;
use Phil\DirectoryBundle\Application\Contract\GenreCategories;
use Phil\DirectoryBundle\Application\Contract\GenreFields;
use Phil\DirectoryBundle\Application\Contract\GenreHours;
use Phil\DirectoryBundle\Application\Contract\GenrePrices;
use Phil\DirectoryBundle\Domain\Exception\ListingRefused;
use Phil\DirectoryBundle\Domain\ValueObject\ListingContact;

/**
 * What a genre adds to its listings when the configuration says so: fields of its own (phil/custom-fields-bundle),
 * categories (phil/taxonomy-bundle), opening hours (phil/opening-hours-bundle), contact cards and prices
 * (phil/money-bundle). Checks what is written under `fields`, `categories`, `openingHours`, `contacts` and `prices`, and reads it back for a page. Data a genre no longer takes stays stored,
 * and is neither shown nor written again.
 */
final readonly class GenreData
{
    public function __construct(
        private ?GenreFields $fields = null,
        private ?GenreCategories $categories = null,
        private ?GenreHours $hours = null,
        private ?GenrePrices $prices = null,
    ) {
    }

    /**
     * The data with what the genre adds checked and in the form it is stored in. A new listing always has its fields
     * checked, for those required and those with a default.
     *
     * @param array<string, mixed>    $data
     * @param array<array-key, mixed> $before the fields the listing had, for those a condition hides
     *
     * @return array<string, mixed>
     *
     * @throws ListingRefused
     */
    public function checked(Genre $genre, array $data, bool $new, array $before = []): array
    {
        $fields = $this->given($data, 'fields');
        $categories = $this->given($data, 'categories');
        $hours = $this->given($data, 'openingHours');
        $contacts = $this->given($data, 'contacts');
        $prices = $this->given($data, 'prices');

        if (null !== $genre->fields && ($new || \array_key_exists('fields', $data))) {
            $data['fields'] = $this->fields?->stored($genre->fields, $fields, $before) ?? throw $this->missing($genre, 'fields', 'phil/custom-fields-bundle');
        } elseif ([] !== $fields) {
            throw $this->none($genre, 'fields of its own');
        }

        if ([] !== $categories) {
            $branch = $genre->categories ?? throw $this->none($genre, 'categories');
            $categories = array_map(static fn (mixed $category): string => \is_string($category) ? $category : throw ListingRefused::because('A category is named by its key or its identifier.'), array_values($categories));
            $data['categories'] = $this->categories?->identifiers($branch, $categories) ?? throw $this->missing($genre, 'categories', 'phil/taxonomy-bundle');
        }

        if ([] !== $hours) {
            if (!$genre->openingHours) {
                throw $this->none($genre, 'opening hours');
            }

            $data['openingHours'] = $this->hours?->stored($hours) ?? throw $this->missing($genre, 'opening hours', 'phil/opening-hours-bundle');
        }

        if ([] !== $contacts) {
            $data['contacts'] = $genre->contacts
                ? array_map(static fn (ListingContact $contact): array => $contact->toArray(), ListingContact::list($contacts))
                : throw $this->none($genre, 'contact cards');
        }

        if ([] !== $prices) {
            if (!$genre->prices) {
                throw $this->none($genre, 'prices');
            }

            $data['prices'] = $this->prices?->stored($prices) ?? throw $this->missing($genre, 'prices', 'phil/money-bundle');
        }

        return $data;
    }

    /**
     * The values of the genre's fields the person of the request sees.
     *
     * @param array<string, mixed> $data normalized
     *
     * @return list<object>
     */
    public function fields(Genre $genre, array $data): array
    {
        $stored = $this->given($data, 'fields');

        return null === $genre->fields || [] === $stored ? [] : $this->fields?->shown($genre->fields, $stored) ?? [];
    }

    /**
     * The opening hours, as the object the functions of phil/opening-hours-bundle read.
     *
     * @param array<string, mixed> $data normalized
     */
    public function hours(Genre $genre, array $data): ?object
    {
        $stored = $this->given($data, 'openingHours');

        return !$genre->openingHours || [] === $stored ? null : $this->hours?->read($stored);
    }

    /**
     * The contact cards everyone sees, in their order.
     *
     * @param array<string, mixed> $data normalized
     *
     * @return list<ContactCard>
     */
    public function contacts(Genre $genre, array $data): array
    {
        return $genre->contacts
            ? array_map(static fn (ListingContact $contact): ContactCard => $contact->card, ListingContact::list(ListingContact::shown($this->given($data, 'contacts'))))
            : [];
    }

    /**
     * The prices, in their order, as the objects a page reads.
     *
     * @param array<string, mixed> $data normalized
     *
     * @return list<object>
     */
    public function prices(Genre $genre, array $data): array
    {
        return $genre->prices ? $this->prices?->read($this->given($data, 'prices')) ?? [] : [];
    }

    /**
     * The categories a version of a listing is in.
     *
     * @param array<string, mixed> $data normalized
     *
     * @return list<ListingCategory>
     */
    public function categories(Genre $genre, ContentReference $listing, array $data, string $locale): array
    {
        $stored = array_values(array_filter($this->given($data, 'categories'), is_string(...)));

        return null === $genre->categories || [] === $stored ? [] : $this->categories?->of($genre->categories, $listing, $stored, $locale) ?? [];
    }

    /**
     * Every category the genre offers.
     *
     * @return list<ListingCategory>
     */
    public function allCategories(Genre $genre, string $locale): array
    {
        return null === $genre->categories ? [] : $this->categories?->all($genre->categories, $locale) ?? [];
    }

    /**
     * The identifiers of the genre's listings in a category or under it; `null` when the genre has no such category.
     *
     * @return list<string>|null
     */
    public function listingsIn(Genre $genre, string $category): ?array
    {
        return null === $genre->categories ? null : $this->categories?->listingsIn($genre->categories, $category);
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<array-key, mixed>
     */
    private function given(array $data, string $key): array
    {
        $value = $data[$key] ?? [];

        return \is_array($value) ? $value : throw ListingRefused::because(\sprintf('"%s" is an array.', $key));
    }

    private function none(Genre $genre, string $what): ListingRefused
    {
        return ListingRefused::because(\sprintf('The listings of the genre "%s" have no %s.', $genre->key, $what));
    }

    private function missing(Genre $genre, string $what, string $package): ListingRefused
    {
        return ListingRefused::because(\sprintf('The %s of the genre "%s" need %s.', $what, $genre->key, $package));
    }
}
