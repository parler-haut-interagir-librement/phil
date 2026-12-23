<?php

declare(strict_types=1);

namespace Phil\UxKitBundle\Application;

use Normalizer;

/**
 * Marks the searched terms of a plain text with `mark` elements, whatever their case, their accents and their
 * ligatures: `ecole` finds `École`, `oeuvre` finds `Œuvre`. The text is escaped.
 */
final readonly class TermHighlighter
{
    private const array LIGATURES = ['œ' => 'oe', 'æ' => 'ae', 'ß' => 'ss'];

    /**
     * @param string|list<string>|null $terms words separated by spaces, or a list of words and phrases
     */
    public function highlight(string $text, string|array|null $terms, bool $isWholeWord = true): string
    {
        $pattern = $this->pattern($terms, $isWholeWord);
        if (null === $pattern) {
            return $this->escape($text);
        }

        preg_match_all('/\X/u', mb_scrub($text, 'UTF-8'), $found);
        $letters = $found[0];
        // The letter of the text each byte of the folded text comes from: a ligature gives two letters, a lone accent none.
        $origins = [];
        $folded = '';

        foreach ($letters as $index => $letter) {
            foreach (str_split($this->fold($letter)) as $byte) {
                $folded .= $byte;
                $origins[] = $index;
            }
        }

        preg_match_all($pattern, $folded, $matches, \PREG_OFFSET_CAPTURE);
        $html = '';
        $end = 0;

        foreach ($matches[0] as [$match, $offset]) {
            $from = max($end, $origins[$offset]);
            $to = $origins[$offset + \strlen($match) - 1] + 1;

            // The second half of a ligature already marked.
            if ($to === $from) {
                continue;
            }

            $html .= $this->escape(implode('', \array_slice($letters, $end, $from - $end)))
                .'<mark>'.$this->escape(implode('', \array_slice($letters, $from, $to - $from))).'</mark>';
            $end = $to;
        }

        return $html.$this->escape(implode('', \array_slice($letters, $end)));
    }

    /**
     * @param string|list<string>|null $terms
     */
    private function pattern(string|array|null $terms, bool $isWholeWord): ?string
    {
        $words = \is_array($terms) ? $terms : explode(' ', (string) preg_replace('/\s+/u', ' ', $terms ?? ''));
        $words = array_filter(array_map(fn (string $word): string => $this->fold(mb_trim($word)), $words), static fn (string $word): bool => '' !== $word);

        if ([] === $words) {
            return null;
        }

        // The longest first: "New York" is marked whole when "New" is searched too.
        usort($words, static fn (string $a, string $b): int => \strlen($b) <=> \strlen($a));
        $any = implode('|', array_map(static fn (string $word): string => preg_quote($word, '/'), $words));

        return $isWholeWord ? '/(?<![\p{L}\p{N}])(?:'.$any.')(?![\p{L}\p{N}])/u' : '/'.$any.'/u';
    }

    private function fold(string $text): string
    {
        $plain = preg_replace('/\p{M}/u', '', (string) Normalizer::normalize($text, Normalizer::FORM_D));

        return strtr(mb_strtolower((string) $plain), self::LIGATURES);
    }

    private function escape(string $text): string
    {
        return htmlspecialchars($text, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8');
    }
}
