<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Domain\Capability;

/**
 * A row that holds what the genre of its listing adds, each optional: the values of the genre's own fields, the
 * categories the listing is in, its opening hours, its contact cards and its prices. Shared by every locale.
 */
interface GenreDataCapable
{
    /**
     * @return array<string, mixed> the stored values, by the key of their field
     */
    public function getFields(): array;

    /**
     * @param array<string, mixed> $fields
     */
    public function setFields(array $fields): void;

    /**
     * @return list<string> category identifiers
     */
    public function getCategories(): array;

    /**
     * @param list<string> $categories
     */
    public function setCategories(array $categories): void;

    /**
     * @return array<string, mixed>|null as `OpeningHoursArray` of phil/opening-hours writes them
     */
    public function getOpeningHours(): ?array;

    /**
     * @param array<string, mixed>|null $openingHours
     */
    public function setOpeningHours(?array $openingHours): void;

    /**
     * @return list<array<string, mixed>> as `ListingContact` writes them, those that are reserved included
     */
    public function getContacts(): array;

    /**
     * @param list<array<string, mixed>> $contacts
     */
    public function setContacts(array $contacts): void;

    /**
     * @return list<array<string, mixed>> as `GenrePrices` writes them
     */
    public function getPrices(): array;

    /**
     * @param list<array<string, mixed>> $prices
     */
    public function setPrices(array $prices): void;
}
