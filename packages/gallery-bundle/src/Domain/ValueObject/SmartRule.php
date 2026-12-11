<?php

declare(strict_types=1);

namespace Phil\GalleryBundle\Domain\ValueObject;

use DateTimeImmutable;
use DateTimeZone;
use Phil\GalleryBundle\Domain\Exception\InvalidGallery;

/**
 * What a smart album gathers from the published photos of the albums its viewer sees: those given every tag, those
 * in any of the categories — each with its descendants —, and those taken within the period, both ends included. A
 * rule names at least one of them.
 */
final readonly class SmartRule
{
    public const int MAX_TERMS = 20;

    public const int MAX_TERM_LENGTH = 64;

    private const string DATE_FORMAT = 'Y-m-d\TH:i:s\Z';

    /**
     * @param list<string> $tags       identifiers of tags, every one of which a photo has
     * @param list<string> $categories identifiers of categories, one of which a photo is in
     */
    private function __construct(
        public array $tags,
        public array $categories,
        public ?DateTimeImmutable $takenFrom,
        public ?DateTimeImmutable $takenUntil,
    ) {
    }

    /**
     * @param list<string> $tags
     * @param list<string> $categories
     */
    public static function of(array $tags = [], array $categories = [], ?DateTimeImmutable $takenFrom = null, ?DateTimeImmutable $takenUntil = null): self
    {
        $takenFrom = self::utc($takenFrom);
        $takenUntil = self::utc($takenUntil);

        if ($takenFrom instanceof DateTimeImmutable && $takenUntil instanceof DateTimeImmutable && $takenFrom > $takenUntil) {
            throw InvalidGallery::because("A smart album's period ends after it starts.");
        }

        $rule = new self(self::terms($tags, 'tag'), self::terms($categories, 'category'), $takenFrom, $takenUntil);

        if ($rule->isEmpty()) {
            throw InvalidGallery::because('A smart album names a tag, a category or a period.');
        }

        return $rule;
    }

    /**
     * The rule `toArray()` wrote, as an album keeps it.
     *
     * @param array<array-key, mixed> $rule
     */
    public static function fromArray(array $rule): self
    {
        foreach (['tags', 'categories'] as $key) {
            if (!\is_array($rule[$key] ?? null) || !array_is_list($rule[$key]) || [] !== array_filter($rule[$key], static fn (mixed $term): bool => !\is_string($term))) {
                throw InvalidGallery::because(\sprintf('A stored smart rule lists its %s as strings.', $key));
            }
        }

        /** @var list<string> $tags */
        $tags = $rule['tags'];
        /** @var list<string> $categories */
        $categories = $rule['categories'];

        return self::of($tags, $categories, self::date($rule['from'] ?? null), self::date($rule['until'] ?? null));
    }

    /**
     * @return array{tags: list<string>, categories: list<string>, from: ?string, until: ?string}
     */
    public function toArray(): array
    {
        return [
            'tags' => $this->tags,
            'categories' => $this->categories,
            'from' => $this->takenFrom?->format(self::DATE_FORMAT),
            'until' => $this->takenUntil?->format(self::DATE_FORMAT),
        ];
    }

    public function namesTerms(): bool
    {
        return [] !== $this->tags || [] !== $this->categories;
    }

    private function isEmpty(): bool
    {
        return !$this->namesTerms() && !$this->takenFrom instanceof DateTimeImmutable && !$this->takenUntil instanceof DateTimeImmutable;
    }

    /**
     * @param list<string> $terms
     *
     * @return list<string>
     */
    private static function terms(array $terms, string $what): array
    {
        $terms = array_unique($terms);

        if (\count($terms) > self::MAX_TERMS) {
            throw InvalidGallery::because(\sprintf('A smart album names at most %d of each kind of term.', self::MAX_TERMS));
        }

        foreach ($terms as $term) {
            if ('' === $term || \strlen($term) > self::MAX_TERM_LENGTH || 1 === preg_match('/[\x00-\x20\x7F]/', $term)) {
                throw InvalidGallery::because(\sprintf('A %s is identified by 1 to %d visible characters.', $what, self::MAX_TERM_LENGTH));
            }
        }

        sort($terms);

        return $terms;
    }

    private static function utc(?DateTimeImmutable $at): ?DateTimeImmutable
    {
        return $at?->setTimezone(new DateTimeZone('UTC'));
    }

    private static function date(mixed $date): ?DateTimeImmutable
    {
        if (null === $date) {
            return null;
        }

        $parsed = \is_string($date) ? DateTimeImmutable::createFromFormat(self::DATE_FORMAT, $date, new DateTimeZone('UTC')) : false;

        if (false === $parsed || $parsed->format(self::DATE_FORMAT) !== $date) {
            throw InvalidGallery::because('A stored smart rule dates its period as YYYY-MM-DDTHH:MM:SSZ.');
        }

        return $parsed;
    }
}
