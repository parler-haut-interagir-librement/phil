<?php

declare(strict_types=1);

namespace Phil\EasyRead\Rule;

use Override;
use Phil\EasyRead\Contract\RuleInterface;
use Phil\EasyRead\Document;
use Phil\EasyRead\Finding;
use Phil\EasyRead\Level;

/**
 * Words longer than the limit, in letters: 15 in plain language, 12 in easy read by default. Each run of letters is
 * measured on its own, so "l'administration" counts the 14 letters of "administration" and "porte-monnaie" the 7 of
 * "monnaie". Each long word is found once, where it first appears, whatever its case.
 */
final readonly class LongWords implements RuleInterface
{
    public const string ID = 'long-words';

    private Limits $limits;

    public function __construct(?Limits $limits = null)
    {
        $this->limits = $limits ?? new Limits(15, 12);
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
        $seen = [];

        foreach ($document->sentences() as [$p, $s, $sentence]) {
            foreach ($sentence->words as $word) {
                preg_match_all('/\p{L}+/u', $word, $runs);

                if ([] === $runs[0]) {
                    continue;
                }

                $letters = max(array_map(static fn (string $run): int => mb_strlen($run, 'UTF-8'), $runs[0]));
                $key = mb_strtolower($word, 'UTF-8');

                if ($letters > $limit && !\in_array($key, $seen, true)) {
                    $seen[] = $key;

                    yield new Finding(self::ID, $p, $s, $word, $letters, $limit);
                }
            }
        }
    }
}
