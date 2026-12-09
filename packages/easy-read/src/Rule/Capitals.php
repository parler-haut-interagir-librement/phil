<?php

declare(strict_types=1);

namespace Phil\EasyRead\Rule;

use Override;
use Phil\EasyRead\Contract\RuleInterface;
use Phil\EasyRead\Document;
use Phil\EasyRead\Finding;
use Phil\EasyRead\Level;

/**
 * Words written in capitals, two letters or more, each found once where it first appears. In plain language only an
 * acronym never explained is found: one explained somewhere in the text, as in "Canada Revenue Agency (CRA)" or "CRA
 * (Canada Revenue Agency)", is not. In easy read every one is found, since the easy-to-read rules avoid both words in
 * capitals and acronyms.
 */
final readonly class Capitals implements RuleInterface
{
    public const string ID = 'capitals';

    #[Override]
    public function id(): string
    {
        return self::ID;
    }

    #[Override]
    public function check(Document $document, Level $level, string $language): iterable
    {
        // In easy read nothing counts as explained: the text searched for an explanation is empty.
        $text = Level::PlainLanguage === $level ? $this->text($document) : '';
        $seen = [];

        foreach ($document->sentences() as [$p, $s, $sentence]) {
            foreach ($sentence->words as $word) {
                if (1 !== preg_match('/^\p{Lu}{2,}$/u', $word) || \in_array($word, $seen, true)) {
                    continue;
                }

                $seen[] = $word;

                // The word holds capital letters only: it needs no quoting in the pattern.
                if (1 === preg_match('/\(\s*'.$word.'\s*\)|(?<![\p{L}\p{N}])'.$word.'\s*\(/u', $text)) {
                    continue;
                }

                yield new Finding(self::ID, $p, $s, $word);
            }
        }
    }

    private function text(Document $document): string
    {
        $lines = [];

        foreach ($document->sentences() as [, , $sentence]) {
            $lines[] = $sentence->text;
        }

        return implode("\n", $lines);
    }
}
