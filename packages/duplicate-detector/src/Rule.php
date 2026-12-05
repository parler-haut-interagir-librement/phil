<?php

declare(strict_types=1);

namespace Phil\DuplicateDetector;

use Phil\DuplicateDetector\Exception\InvalidConfiguration;
use Phil\DuplicateDetector\Normalizer\NormalizerInterface;
use Phil\DuplicateDetector\Similarity\SimilarityInterface;

/**
 * How one field weighs in a comparison: its normalizers, its similarity, and its levels of agreement, from the
 * strictest to the last, which starts at 0 and weighs a disagreement.
 *
 * A sensitive field — a birth date, a health number — is compared only when the caller says it may be.
 */
final readonly class Rule
{
    /**
     * @param list<Level>               $levels      2 to 8, their similarities strictly decreasing, the last at 0
     * @param list<NormalizerInterface> $normalizers applied in order to both values before they are compared
     */
    public function __construct(
        public string $field,
        public SimilarityInterface $similarity,
        public array $levels,
        public array $normalizers = [],
        public bool $sensitive = false,
    ) {
        if (!Record::isFieldName($field)) {
            throw InvalidConfiguration::because(\sprintf('a rule names a field of 1 to 64 ASCII letters, digits, "_", "." or "-", starting with a letter; got "%s"', $field));
        }

        $count = \count($levels);

        if ($count < 2 || $count > 8) {
            throw InvalidConfiguration::because(\sprintf('the rule of "%s" has 2 to 8 levels; got %d', $field, $count));
        }

        foreach ($levels as $index => $level) {
            if ($index > 0 && $level->atLeast >= $levels[$index - 1]->atLeast) {
                throw InvalidConfiguration::because(\sprintf('the levels of the rule of "%s" go from the strictest to the loosest', $field));
            }
        }

        if (0.0 !== $levels[$count - 1]->atLeast) {
            throw InvalidConfiguration::because(\sprintf('the last level of the rule of "%s" starts at 0, to weigh a disagreement', $field));
        }
    }

    /**
     * A rule of two levels: agreement from a similarity of `$atLeast`, with its chances `$m` and `$u`, and disagreement
     * below, with the chances left, 1 - m and 1 - u.
     *
     * @param list<NormalizerInterface> $normalizers
     */
    public static function agreement(string $field, SimilarityInterface $similarity, float $m, float $u, float $atLeast = 1.0, array $normalizers = [], bool $sensitive = false): self
    {
        if (!($atLeast > 0.0) || !($atLeast <= 1.0)) {
            throw InvalidConfiguration::because(\sprintf('the agreement of the rule of "%s" starts at a similarity above 0 and up to 1; got %s', $field, InvalidConfiguration::number($atLeast)));
        }

        return new self($field, $similarity, [new Level($atLeast, $m, $u), new Level(0.0, 1.0 - $m, 1.0 - $u)], $normalizers, $sensitive);
    }

    /**
     * The value this rule compares: normalized, or null when the record has none or only white space.
     */
    public function normalize(?string $value): ?string
    {
        if (null === $value) {
            return null;
        }

        foreach ($this->normalizers as $normalizer) {
            $value = $normalizer->normalize($value);
        }

        return '' === trim($value) ? null : $value;
    }

    /**
     * The index of the first level a similarity reaches.
     */
    public function level(float $similarity): int
    {
        foreach ($this->levels as $index => $level) {
            if ($similarity >= $level->atLeast) {
                return $index;
            }
        }

        return \count($this->levels) - 1;
    }
}
