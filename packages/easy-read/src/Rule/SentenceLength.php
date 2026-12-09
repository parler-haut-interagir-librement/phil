<?php

declare(strict_types=1);

namespace Phil\EasyRead\Rule;

use Override;
use Phil\EasyRead\Contract\RuleInterface;
use Phil\EasyRead\Document;
use Phil\EasyRead\Finding;
use Phil\EasyRead\Level;

/**
 * Sentences longer than the limit, in words: 25 in plain language, 15 in easy read by default. Plain-language guides
 * place the mean between 15 and 20 words and the longest near 25; the easy-to-read rules ask for short sentences, one
 * idea each.
 */
final readonly class SentenceLength implements RuleInterface
{
    public const string ID = 'sentence-length';

    private Limits $limits;

    public function __construct(?Limits $limits = null)
    {
        $this->limits = $limits ?? new Limits(25, 15);
    }

    #[Override]
    public function id(): string
    {
        return self::ID;
    }

    #[Override]
    public function check(Document $document, Level $level, string $language): iterable
    {
        $limit = $this->limits->at($level);

        foreach ($document->sentences() as [$p, $s, $sentence]) {
            $words = \count($sentence->words);

            if ($words > $limit) {
                yield new Finding(self::ID, $p, $s, $sentence->text, $words, $limit);
            }
        }
    }
}
