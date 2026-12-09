<?php

declare(strict_types=1);

namespace Phil\EasyRead;

/**
 * What a rule found, and where: the paragraph and the sentence, both counted from 1, the sentence 0 when the finding is
 * about the whole paragraph; a short excerpt; and, for a rule that measures, the measure and the limit it went past.
 */
final readonly class Finding
{
    /** The most characters of an excerpt. */
    public const int MAX_EXCERPT = 80;

    public string $excerpt;

    public function __construct(
        public string $rule,
        public int $paragraph,
        public int $sentence,
        string $excerpt,
        public ?int $measure = null,
        public ?int $limit = null,
    ) {
        $this->excerpt = self::cut($excerpt, self::MAX_EXCERPT);
    }

    /**
     * The text cut to at most `$length` characters, "…" in place of what is cut.
     */
    public static function cut(string $text, int $length): string
    {
        return mb_strlen($text, 'UTF-8') <= $length ? $text : mb_substr($text, 0, $length - 1, 'UTF-8').'…';
    }

    /**
     * @return array{rule: string, paragraph: int, sentence: int, excerpt: string, measure: ?int, limit: ?int}
     */
    public function toArray(): array
    {
        return [
            'rule' => $this->rule,
            'paragraph' => $this->paragraph,
            'sentence' => $this->sentence,
            'excerpt' => $this->excerpt,
            'measure' => $this->measure,
            'limit' => $this->limit,
        ];
    }
}
