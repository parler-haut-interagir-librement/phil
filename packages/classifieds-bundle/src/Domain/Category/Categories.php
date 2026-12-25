<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Domain\Category;

use Phil\ClassifiedsBundle\Domain\AdDetails;
use Phil\ClassifiedsBundle\Domain\Exception\AdProblem;
use Phil\ClassifiedsBundle\Domain\Exception\InvalidAd;
use Phil\ClassifiedsBundle\Domain\Exception\InvalidCategory;

/**
 * The categories of the site, in the order they are declared.
 *
 * An ad outlives its category and its fields: one written before the configuration changed is still read, and only
 * checked again when its author rewrites it.
 */
final readonly class Categories
{
    /** @var array<string, Category> */
    private array $byKey;

    /**
     * @param list<Category> $categories
     *
     * @throws InvalidCategory
     */
    public function __construct(array $categories)
    {
        $byKey = [];

        foreach ($categories as $category) {
            if (isset($byKey[$category->key])) {
                throw InvalidCategory::because(\sprintf('The category "%s" is declared twice.', $category->key));
            }

            $byKey[$category->key] = $category;
        }

        $this->byKey = $byKey;
    }

    /**
     * @return list<Category>
     */
    public function all(): array
    {
        return array_values($this->byKey);
    }

    public function find(string $key): ?Category
    {
        return $this->byKey[$key] ?? null;
    }

    /**
     * The category of the ad, once it takes each of its fields.
     *
     * @throws InvalidAd
     */
    public function check(AdDetails $details): Category
    {
        $category = $this->find($details->category)
            ?? throw InvalidAd::because(AdProblem::UnknownCategory, 'The site has no such category.');

        foreach (array_keys($details->fields) as $key) {
            if (!isset($category->fields[$key])) {
                throw InvalidAd::field(AdProblem::UnknownField, $key, \sprintf('The category "%s" has no such field.', $category->key));
            }
        }

        foreach ($category->fields as $key => $field) {
            if (!\array_key_exists($key, $details->fields)) {
                if ($field->required) {
                    throw InvalidAd::field(AdProblem::MissingField, $key, \sprintf('The category "%s" requires the field "%s".', $category->key, $key));
                }

                continue;
            }

            if (!$field->takes($details->fields[$key])) {
                throw InvalidAd::field(AdProblem::InvalidField, $key, \sprintf('The field "%s" does not take this value.', $key));
            }
        }

        return $category;
    }
}
