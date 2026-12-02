<?php

declare(strict_types=1);

namespace Phil\GlossaryBundle\Application\Terminology;

use Phil\GlossaryBundle\Application\Matching\HtmlText;
use Phil\GlossaryBundle\Application\Matching\TermMatcher;

/**
 * Proposes the spelling a glossary keeps where a text uses one it corrects — `BANQ` written for `BAnQ` — and applies
 * the proposals an editor accepts.
 *
 * Quotations keep the spelling of their source: the content of `blockquote`, `q` and `cite` is not read, nor code,
 * links, form controls, or an element marked `data-glossary="off"`. A spelling to correct compares as written, its
 * case included.
 */
final readonly class SpellingCheck
{
    /** The elements whose content is never corrected, by default. */
    public const array SKIPPED = ['blockquote', 'button', 'cite', 'code', 'kbd', 'math', 'option', 'pre', 'q', 'samp', 'select', 'svg', 'template', 'var'];

    /** @var array<string, true> */
    private array $skipped;

    /**
     * @param list<string> $skipped the elements whose content is not corrected
     */
    public function __construct(
        private int $maxLength = 1_000_000,
        array $skipped = self::SKIPPED,
    ) {
        $this->skipped = array_fill_keys(array_map(strtolower(...), $skipped), true);
    }

    /**
     * The proposals for an HTML text, in order.
     *
     * @return list<SpellingSuggestion>
     */
    public function suggest(string $html, TermMatcher $matcher): array
    {
        if ($matcher->isEmpty() || \strlen($html) > $this->maxLength || !mb_check_encoding($html, 'UTF-8')) {
            return [];
        }

        $suggestions = [];

        foreach (HtmlText::runs($html, $this->skipped) as [$start, $text]) {
            foreach ($matcher->find($text) as $hit) {
                $suggestions[] = new SpellingSuggestion($start + $hit->offset, $hit->text, $hit->entry->label->text, $hit->entry->slug->value);
            }
        }

        return $suggestions;
    }

    /**
     * The text with the accepted proposals applied, from the end of the text to its start. A proposal whose text is no
     * longer at its offset, or that overlaps one applied already, is left out: the text may have changed since it was
     * checked.
     *
     * @param list<SpellingSuggestion> $accepted
     */
    public function apply(string $html, array $accepted): string
    {
        usort($accepted, static fn (SpellingSuggestion $a, SpellingSuggestion $b): int => $b->offset <=> $a->offset);
        $limit = \strlen($html);

        foreach ($accepted as $suggestion) {
            if ($suggestion->offset < 0 || $suggestion->offset + $suggestion->length() > $limit || '' === $suggestion->found || substr($html, $suggestion->offset, $suggestion->length()) !== $suggestion->found) {
                continue;
            }

            $html = substr_replace($html, htmlspecialchars($suggestion->preferred, \ENT_QUOTES | \ENT_SUBSTITUTE | \ENT_HTML5), $suggestion->offset, $suggestion->length());
            $limit = $suggestion->offset;
        }

        return $html;
    }
}
