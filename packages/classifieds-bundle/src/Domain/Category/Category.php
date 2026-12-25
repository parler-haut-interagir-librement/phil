<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Domain\Category;

use Phil\ClassifiedsBundle\Domain\Exception\InvalidCategory;
use Phil\Listings\KindPolicy;

/**
 * A category of ads, with its own fields, the warning of its products and the youngest age it answers to.
 */
final readonly class Category
{
    /** With the other criteria of an ad, under the 32 phil/listings takes. */
    public const int MAX_FIELDS = 20;

    /**
     * @param array<string, Field> $fields by their key
     */
    private function __construct(
        public string $key,
        public string $label,
        public array $fields,
        public ?RiskNotice $notice,
        public ?int $minimumAge,
    ) {
    }

    /**
     * @param string      $label      a message of the application's own catalogue, or plain text
     * @param list<Field> $fields
     * @param int|null    $minimumAge the youngest age that may answer an ad of the category
     *
     * @throws InvalidCategory
     */
    public static function of(string $key, string $label, array $fields = [], ?RiskNotice $notice = null, ?int $minimumAge = null): self
    {
        if (\strlen($key) > Field::KEY_LENGTH || 1 !== preg_match(Field::KEY_PATTERN, $key)) {
            throw InvalidCategory::because(\sprintf('The key of a category is 1 to %d lowercase ASCII letters and digits after a letter, in segments separated by "_" or "-"; "%s" is not.', Field::KEY_LENGTH, $key));
        }

        if (\count($fields) > self::MAX_FIELDS) {
            throw InvalidCategory::because(\sprintf('The category "%s" has more than %d fields.', $key, self::MAX_FIELDS));
        }

        if (null !== $minimumAge && ($minimumAge < 0 || $minimumAge > KindPolicy::MAX_AGE)) {
            throw InvalidCategory::because(\sprintf('The minimum age of the category "%s" is from 0 to %d; %d is not.', $key, KindPolicy::MAX_AGE, $minimumAge));
        }

        $byKey = [];

        foreach ($fields as $field) {
            if (isset($byKey[$field->key])) {
                throw InvalidCategory::because(\sprintf('The category "%s" has two fields "%s".', $key, $field->key));
            }

            $byKey[$field->key] = $field;
        }

        return new self($key, $label, $byKey, $notice, $minimumAge);
    }
}
