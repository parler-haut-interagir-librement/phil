<?php

declare(strict_types=1);

namespace Phil\GlossaryBundle\Application\Rendering;

use Phil\GlossaryBundle\Application\Contract\TermUrlsInterface;
use Phil\GlossaryBundle\Application\Matching\HtmlText;
use Phil\GlossaryBundle\Application\Matching\TermMatcher;
use Phil\GlossaryBundle\Domain\ValueObject\GlossaryEntry;
use Phil\GlossaryBundle\Domain\ValueObject\GlossaryScope;
use Phil\GlossaryBundle\Domain\ValueObject\Spelling;

/**
 * Links the terms of a glossary in an HTML text: the first time a term appears, its spelling becomes a link to its
 * definition on the glossary page —
 * `<a class="glossary-term" href="/glossary#isbn" data-glossary-term="isbn">ISBN</a>` —, wrapped around an `<abbr>`
 * holding its expansion when it has one. Without an address, the spelling is marked by an `<abbr>` or a `<span>` of the
 * same class.
 *
 * Headings, links, code, preformatted text, form controls, `<abbr>` and `<dfn>` are never read, nor the content of an
 * element marked `data-glossary="off"`; the application adds elements of its own to skip. A later spelling of a term
 * already linked stays as it is, and so does the spelling of a term the caller excepts — the term a page defines. The
 * spelling written in the text is kept, its case and entities included.
 *
 * A text longer than the limit, or not valid UTF-8, comes back as it is; so does any text past the most links.
 */
final readonly class GlossaryLinker
{
    /** The elements whose content is never linked, by default. */
    public const array SKIPPED = ['a', 'abbr', 'button', 'code', 'dfn', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'kbd', 'label', 'math', 'object', 'option', 'pre', 'samp', 'select', 'svg', 'template', 'var'];

    public const int MAX_LINKS = 50;

    public const int MAX_LENGTH = 1_000_000;

    /** @var array<string, true> */
    private array $skipped;

    /**
     * @param bool         $firstOnly whether only the first spelling of each term is linked
     * @param int          $maxLinks  the most links one text receives
     * @param int          $maxLength the longest text read, in bytes
     * @param list<string> $skipped   the elements whose content is not linked
     */
    public function __construct(
        private TermUrlsInterface $urls,
        private bool $firstOnly = true,
        private int $maxLinks = self::MAX_LINKS,
        private int $maxLength = self::MAX_LENGTH,
        array $skipped = self::SKIPPED,
    ) {
        $this->skipped = array_fill_keys(array_map(strtolower(...), $skipped), true);
    }

    /**
     * @param list<string> $except the slugs of the terms never linked in this text
     */
    public function link(string $html, TermMatcher $matcher, GlossaryScope $scope, array $except = []): string
    {
        if ($matcher->isEmpty() || $this->maxLinks < 1 || \strlen($html) > $this->maxLength || !mb_check_encoding($html, 'UTF-8')) {
            return $html;
        }

        $done = array_fill_keys($except, true);
        $output = '';
        $copied = 0;
        $links = 0;

        foreach (HtmlText::runs($html, $this->skipped) as [$start, $text]) {
            foreach ($matcher->find($text) as $hit) {
                $slug = $hit->entry->slug->value;

                if (isset($done[$slug])) {
                    continue;
                }

                $offset = $start + $hit->offset;
                $output .= substr($html, $copied, $offset - $copied).$this->mark($hit->entry, $scope, $hit->text);
                $copied = $offset + $hit->length();

                if ($this->firstOnly) {
                    $done[$slug] = true;
                }

                if (++$links >= $this->maxLinks) {
                    break 2;
                }
            }
        }

        return $output.substr($html, $copied);
    }

    /**
     * The mark of one term around a text already escaped for HTML.
     */
    public function mark(GlossaryEntry $entry, GlossaryScope $scope, string $html): string
    {
        $slug = $this->escape($entry->slug->value);
        $url = LinkTarget::safe($this->urls->url($entry, $scope));
        $title = $entry->expansion instanceof Spelling ? $this->escape($entry->expansion->text) : null;

        if (null === $url) {
            return null === $title
                ? \sprintf('<span class="glossary-term" data-glossary-term="%s">%s</span>', $slug, $html)
                : \sprintf('<abbr class="glossary-term" data-glossary-term="%s" title="%s">%s</abbr>', $slug, $title, $html);
        }

        return \sprintf(
            '<a class="glossary-term" href="%s" data-glossary-term="%s">%s</a>',
            $this->escape($url),
            $slug,
            null === $title ? $html : \sprintf('<abbr title="%s">%s</abbr>', $title, $html),
        );
    }

    private function escape(string $text): string
    {
        return htmlspecialchars($text, \ENT_QUOTES | \ENT_SUBSTITUTE | \ENT_HTML5);
    }
}
