<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Application\Capability;

use Phil\ContentBundle\Application\DataMapper\SubmittedData;
use Phil\ContentBundle\Application\Pipeline\DataMapper;
use Phil\ContentBundle\Application\Pipeline\Merger;
use Phil\ContentBundle\Application\Pipeline\Normalizer;
use Phil\ContentBundle\Domain\Content\DimensionContent;
use Phil\ContentBundle\Domain\Exception\InvalidContent;
use Phil\DirectoryBundle\Domain\Capability\GenreDataCapable;

/**
 * What the genre adds to a listing through the pipeline of content-bundle: `fields`, `categories`, `openingHours`,
 * `contacts` and `prices`, kept on the shared row, carried by publishing, and normalized back. `GenreData` checks them before.
 */
final readonly class GenreDataPipeline implements DataMapper, Merger, Normalizer
{
    public function map(DimensionContent $unlocalized, DimensionContent $localized, array $data): void
    {
        if (!$unlocalized instanceof GenreDataCapable) {
            return;
        }

        if (SubmittedData::has($data, 'fields')) {
            $unlocalized->setFields($this->named(SubmittedData::map($data, 'fields')) ?? []);
        }

        if (SubmittedData::has($data, 'categories')) {
            $unlocalized->setCategories(SubmittedData::stringList($data, 'categories'));
        }

        if (SubmittedData::has($data, 'openingHours')) {
            $unlocalized->setOpeningHours($this->named(SubmittedData::map($data, 'openingHours')));
        }

        if (SubmittedData::has($data, 'contacts')) {
            $unlocalized->setContacts($this->items($data, 'contacts'));
        }

        if (SubmittedData::has($data, 'prices')) {
            $unlocalized->setPrices($this->items($data, 'prices'));
        }
    }

    public function merge(DimensionContent $target, DimensionContent $source): void
    {
        if (!$target instanceof GenreDataCapable || !$source instanceof GenreDataCapable) {
            return;
        }

        if ([] !== $source->getFields()) {
            $target->setFields($source->getFields());
        }

        if ([] !== $source->getCategories()) {
            $target->setCategories($source->getCategories());
        }

        if (null !== $source->getOpeningHours()) {
            $target->setOpeningHours($source->getOpeningHours());
        }

        if ([] !== $source->getContacts()) {
            $target->setContacts($source->getContacts());
        }

        if ([] !== $source->getPrices()) {
            $target->setPrices($source->getPrices());
        }
    }

    public function normalize(DimensionContent $content): array
    {
        return $content instanceof GenreDataCapable ? [
            'fields' => $content->getFields(),
            'categories' => $content->getCategories(),
            'openingHours' => $content->getOpeningHours(),
            'contacts' => $content->getContacts(),
            'prices' => $content->getPrices(),
        ] : [];
    }

    /**
     * @param array<array-key, mixed> $data
     *
     * @return list<array<string, mixed>>
     */
    private function items(array $data, string $key): array
    {
        $items = [];

        foreach (SubmittedData::map($data, $key) ?? [] as $item) {
            $items[] = $this->named(\is_array($item) ? $item : null) ?? throw InvalidContent::because(\sprintf('"%s" is a list of arrays.', $key));
        }

        return $items;
    }

    /**
     * The entries under a name; one under a number is no field.
     *
     * @param array<array-key, mixed>|null $values
     *
     * @return array<string, mixed>|null
     */
    private function named(?array $values): ?array
    {
        return null === $values ? null : array_filter($values, is_string(...), \ARRAY_FILTER_USE_KEY);
    }
}
