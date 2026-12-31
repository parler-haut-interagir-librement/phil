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
}
