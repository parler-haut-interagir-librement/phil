<?php

declare(strict_types=1);

namespace Phil\TranslationMemory\Memory;

use Phil\TranslationMemory\Exception\InvalidConfiguration;
use Phil\TranslationMemory\Fingerprint;
use Phil\TranslationMemory\LanguageTag;
use Phil\TranslationMemory\Segment;
use Phil\TranslationMemory\SegmentState;
use Phil\TranslationMemory\Text;
use Phil\TranslationMemory\Variants;

/**
 * The translation memory: what was translated before, proposed for a new source.
 *
 * An exact match is a unit of the same source fingerprint, scored 1. A fuzzy match is a unit whose plain source is
 * close enough: the store gives the units whose length can still reach the minimum score, the trigrams sort them, and
 * the best of them — the shortlist — are scored by their Levenshtein distance. A fuzzy match of the same words with
 * other tags scores 0.99. Matches come best first, one per target text, at most `$limit`.
 *
 * The score then loses the penalty of the unit's reliability, so that an exact match nobody reviewed is not shown as
 * sure. The minimum applies to the likeness of the texts, before the penalty. The exact matches of the context looked up
 * come before every other match, whatever their score.
 *
 * A regional variant — `fr-CA` among the `Variants` — reads the units of its own language and those of its parent:
 * a `fr` unit is proposed for a `fr-CA` segment, after a `fr-CA` unit of the same score.
 */
final readonly class TranslationMemory
{
    /**
     * @throws InvalidConfiguration when the minimum is not above 0 and at most 1, or the limit or the shortlist is
     *                              below 1
     */
    public function __construct(
        private MemoryStore $store,
        private float $minimum = 0.7,
        private int $limit = 5,
        private int $shortlist = 50,
        private Variants $variants = new Variants(),
        private Penalties $penalties = new Penalties(),
    ) {
        if ($minimum <= 0.0 || $minimum > 1.0) {
            throw InvalidConfiguration::because(\sprintf('The minimum score is above 0 and at most 1; got %s.', $minimum));
        }

        if ($limit < 1 || $shortlist < 1) {
            throw InvalidConfiguration::because(\sprintf('The limit and the shortlist are at least 1; got %d and %d.', $limit, $shortlist));
        }
    }

    /**
     * The matches of a source text, best first.
     *
     * @param ?string $context the place the text is translated for, named as when the memory learnt from it
     *
     * @return list<MemoryMatch>
     */
    public function lookup(string $source, LanguageTag $sourceLanguage, LanguageTag $targetLanguage, ?string $context = null): array
    {
        $fingerprint = Fingerprint::of($source);
        $plain = Text::plain($source);
        $ranked = [];

        foreach ($this->variants->chain($targetLanguage) as $rank => $language) {
            foreach ($this->store->exact($sourceLanguage, $language, $fingerprint) as $unit) {
                $ranked[] = [$this->match($unit, 1.0, MatchKind::Exact, $context), $rank];
            }

            if (1.0 > $this->minimum) {
                foreach ($this->fuzzy($plain, $fingerprint, $sourceLanguage, $language, $context) as $match) {
                    $ranked[] = [$match, $rank];
                }
            }
        }

        usort($ranked, static fn (array $a, array $b): int => [self::isFirst($b[0]), $b[0]->score, $b[0]->sameContext, $a[1]] <=> [self::isFirst($a[0]), $a[0]->score, $a[0]->sameContext, $b[1]]);
        $kept = [];

        foreach ($ranked as [$match]) {
            $kept[$match->unit->target] ??= $match;
        }

        return \array_slice(array_values($kept), 0, $this->limit);
    }

    /**
     * Keeps the translation of a segment, when it is translated or reviewed; its state gives its reliability.
     *
     * @param ?string $origin  where the translation comes from, a document or a file
     * @param ?string $context the place it was written for, named as when that place is looked up
     *
     * @return bool whether the segment was kept
     */
    public function learn(Segment $segment, LanguageTag $sourceLanguage, LanguageTag $targetLanguage, ?string $origin = null, ?string $context = null): bool
    {
        $target = $segment->isUsable() ? $segment->target : null;

        if (null === $target || !Text::hasWords($segment->source) || !Text::hasWords($target)) {
            return false;
        }

        $this->store->add(new MemoryUnit($sourceLanguage, $targetLanguage, $segment->source, $target, $origin, $context, SegmentState::Reviewed === $segment->state ? Reliability::Reviewed : Reliability::Unreviewed));

        return true;
    }

    private static function isFirst(MemoryMatch $match): bool
    {
        return $match->sameContext && MatchKind::Exact === $match->kind;
    }

    private function match(MemoryUnit $unit, float $likeness, MatchKind $kind, ?string $context): MemoryMatch
    {
        $penalty = $this->penalties->of($unit->reliability);

        return new MemoryMatch($unit, max(0.0, $likeness - $penalty), $kind, null !== $context && $context === $unit->context, $penalty);
    }

    /**
     * @return list<MemoryMatch>
     */
    private function fuzzy(string $plain, Fingerprint $fingerprint, LanguageTag $sourceLanguage, LanguageTag $targetLanguage, ?string $context): array
    {
        $trigrams = Similarity::trigrams($plain);
        $length = mb_strlen($plain);
        $sorted = [];

        foreach ($this->store->candidates($sourceLanguage, $targetLanguage, (int) ceil($length * $this->minimum - Similarity::EPSILON), (int) floor($length / $this->minimum + Similarity::EPSILON)) as $unit) {
            if (!$unit->fingerprint->equals($fingerprint)) {
                $sorted[] = [Similarity::dice($trigrams, Similarity::trigrams($unit->plain)), $unit];
            }
        }

        usort($sorted, static fn (array $a, array $b): int => $b[0] <=> $a[0]);
        $matches = [];

        foreach (\array_slice($sorted, 0, $this->shortlist) as [, $unit]) {
            $score = Similarity::score($plain, $unit->plain, $this->minimum);

            if ($score >= $this->minimum) {
                $matches[] = $this->match($unit, min($score, 0.99), MatchKind::Fuzzy, $context);
            }
        }

        return $matches;
    }
}
