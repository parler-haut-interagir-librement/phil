<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Domain\Capability;

/**
 * @phpstan-require-implements GenreDataCapable
 */
trait GenreDataTrait
{
    /** @var array<string, mixed>|null */
    private ?array $fields = null;

    /** @var list<string>|null */
    private ?array $categories = null;

    /** @var array<string, mixed>|null */
    private ?array $openingHours = null;

    /** @var list<array<string, mixed>>|null */
    private ?array $contacts = null;

    /** @var list<array<string, mixed>>|null */
    private ?array $prices = null;

    /**
     * @return array<string, mixed>
     */
    public function getFields(): array
    {
        return $this->fields ?? [];
    }

    /**
     * @param array<string, mixed> $fields
     */
    public function setFields(array $fields): void
    {
        $this->fields = [] === $fields ? null : $fields;
    }

    /**
     * @return list<string>
     */
    public function getCategories(): array
    {
        return $this->categories ?? [];
    }

    /**
     * @param list<string> $categories
     */
    public function setCategories(array $categories): void
    {
        $this->categories = [] === $categories ? null : $categories;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getOpeningHours(): ?array
    {
        return $this->openingHours;
    }

    /**
     * @param array<string, mixed>|null $openingHours
     */
    public function setOpeningHours(?array $openingHours): void
    {
        $this->openingHours = $openingHours;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getContacts(): array
    {
        return $this->contacts ?? [];
    }

    /**
     * @param list<array<string, mixed>> $contacts
     */
    public function setContacts(array $contacts): void
    {
        $this->contacts = [] === $contacts ? null : $contacts;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getPrices(): array
    {
        return $this->prices ?? [];
    }

    /**
     * @param list<array<string, mixed>> $prices
     */
    public function setPrices(array $prices): void
    {
        $this->prices = [] === $prices ? null : $prices;
    }
}
