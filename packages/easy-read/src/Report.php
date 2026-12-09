<?php

declare(strict_types=1);

namespace Phil\EasyRead;

/**
 * What the checks found in a text, rule by rule, and what the text measures: paragraphs, sentences and words.
 *
 * No single readability score decides here: the formulas made for English, such as Flesch, do not hold for French, and
 * ISO 24495-1 asks whether readers find, understand and use the text, which only readers can say. The measures help
 * the person who writes; the findings point at sentences to look at again.
 */
final readonly class Report
{
    /** The most findings a report keeps; the rest are counted, not kept. */
    public const int MAX_FINDINGS = 1000;

    /**
     * @param list<Finding> $findings
     */
    public function __construct(
        public Level $level,
        public string $locale,
        public array $findings,
        public int $paragraphs,
        public int $sentences,
        public int $words,
        public bool $truncated = false,
    ) {
    }

    public function isClean(): bool
    {
        return [] === $this->findings;
    }

    /**
     * The rules that found something, each once, in the order of their first finding.
     *
     * @return list<string>
     */
    public function rules(): array
    {
        return array_values(array_unique(array_map(static fn (Finding $finding): string => $finding->rule, $this->findings)));
    }

    /**
     * @return list<Finding>
     */
    public function findingsOf(string $rule): array
    {
        return array_values(array_filter($this->findings, static fn (Finding $finding): bool => $rule === $finding->rule));
    }

    /**
     * The mean number of words in a sentence, rounded to one decimal: a measure for the writer, never a criterion.
     */
    public function meanSentenceLength(): float
    {
        return 0 === $this->sentences ? 0.0 : round($this->words / $this->sentences, 1);
    }

    /**
     * @return array{level: string, locale: string, paragraphs: int, sentences: int, words: int, mean_sentence_length: float, truncated: bool, findings: list<array{rule: string, paragraph: int, sentence: int, excerpt: string, measure: ?int, limit: ?int}>}
     */
    public function toArray(): array
    {
        return [
            'level' => $this->level->value,
            'locale' => $this->locale,
            'paragraphs' => $this->paragraphs,
            'sentences' => $this->sentences,
            'words' => $this->words,
            'mean_sentence_length' => $this->meanSentenceLength(),
            'truncated' => $this->truncated,
            'findings' => array_map(static fn (Finding $finding): array => $finding->toArray(), $this->findings),
        ];
    }
}
