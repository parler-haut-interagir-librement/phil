<?php

declare(strict_types=1);

namespace Phil\OpenData;

use Phil\OpenData\Exception\InvalidOpenData;

/**
 * A dataset the site publishes: what it is, under which licence, its columns, and where its rows come from.
 *
 * A dataset drawn from personal information is always an aggregate: dimensions and one count per row, nothing that
 * identifies a person directly (section 5 of the Québec regulation, chapter A-2.1, r. 0.1). It names its line of the
 * register of anonymizations, where its purposes, supervisor, techniques and analyses are recorded, and the threshold
 * under which a count is suppressed.
 */
final readonly class Dataset
{
    public const int DEFAULT_THRESHOLD = 5;

    /** A count of 1 or 2 singles out one person or lets two of them know about each other. */
    public const int MIN_THRESHOLD = 3;

    private const string ID = '/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/';

    /**
     * @param list<Field>  $fields   the columns, in their order in the file
     * @param list<string> $keywords
     */
    private function __construct(
        public string $id,
        public string $title,
        public string $description,
        public Licence $licence,
        public string $publisher,
        public array $fields,
        public array $keywords,
        public Source $source,
        public ?string $anonymizationId,
        public ?string $countField,
        public int $threshold,
    ) {
        if (1 !== preg_match(self::ID, $id) || \strlen($id) > 100) {
            throw InvalidOpenData::because('a dataset id holds 1 to 100 lowercase letters and digits, in words joined by hyphens');
        }

        $this->checkText('title', $title, 200);
        $this->checkText('description', $description, 5_000);
        $this->checkText('publisher', $publisher, 200);

        foreach ($keywords as $keyword) {
            $this->checkText('keyword', $keyword, 100);
        }

        if ([] === $fields) {
            throw InvalidOpenData::because('a dataset has at least one field');
        }

        $names = array_map(static fn (Field $field): string => $field->name, $fields);

        if (\count(array_unique($names)) !== \count($names)) {
            throw InvalidOpenData::because('the fields of a dataset have distinct names');
        }
    }

    /**
     * A dataset of facts that concern no one: a budget, opening hours, the catalogue of a library.
     *
     * @param list<Field>  $fields
     * @param list<string> $keywords
     *
     * @throws InvalidOpenData when the id, a text or a field breaks a rule of its form
     */
    public static function nonPersonal(string $id, string $title, string $description, Licence $licence, string $publisher, array $fields, array $keywords = []): self
    {
        return new self($id, $title, $description, $licence, $publisher, $fields, $keywords, Source::NonPersonal, null, null, self::DEFAULT_THRESHOLD);
    }

    /**
     * An aggregate drawn from personal information: one row per combination of its dimensions, with the number of
     * people, or of their records, the row counts. Counts from 1 to `$threshold - 1` are suppressed, and others with
     * them so that no suppressed count can be worked out from the rest of its line.
     *
     * @param list<Field>  $dimensions
     * @param list<string> $keywords
     * @param string       $anonymizationId the identifier of its line in the register of anonymizations
     *
     * @throws InvalidOpenData when a text or a field breaks a rule of its form, the count is not an integer field after
     *                         the dimensions, or the threshold is below the minimum
     */
    public static function aggregate(
        string $id,
        string $title,
        string $description,
        Licence $licence,
        string $publisher,
        array $dimensions,
        Field $count,
        string $anonymizationId,
        int $threshold = self::DEFAULT_THRESHOLD,
        array $keywords = [],
    ): self {
        if (FieldType::Integer !== $count->type) {
            throw InvalidOpenData::because('the count of an aggregate is an integer field');
        }

        if (1 !== preg_match('/\A[^\x00-\x20\x7F]{1,255}\z/u', $anonymizationId)) {
            throw InvalidOpenData::because('the identifier of a line of the register of anonymizations holds 1 to 255 printable characters, without spaces');
        }

        if ($threshold < self::MIN_THRESHOLD) {
            throw InvalidOpenData::because(\sprintf('the threshold of an aggregate is at least %d', self::MIN_THRESHOLD));
        }

        return new self($id, $title, $description, $licence, $publisher, [...$dimensions, $count], $keywords, Source::PersonalInformation, $anonymizationId, $count->name, $threshold);
    }

    public function isAggregate(): bool
    {
        return Source::PersonalInformation === $this->source;
    }

    /**
     * The fields that identify a row: every field but the count of an aggregate.
     *
     * @return list<Field>
     */
    public function dimensions(): array
    {
        return null === $this->countField ? $this->fields : \array_slice($this->fields, 0, -1);
    }

    private function checkText(string $what, string $text, int $maximum): void
    {
        if (1 !== preg_match(\sprintf('/\A[^\x00-\x08\x0B-\x1F\x7F]{1,%d}\z/u', $maximum), $text) || trim($text) !== $text) {
            throw InvalidOpenData::because(\sprintf('a %s holds 1 to %d characters, without control characters or spaces around them', $what, $maximum));
        }
    }
}
