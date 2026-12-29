<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Infrastructure\Html;

use Closure;
use Dom\Attr;
use Dom\Element;
use Dom\HTMLDocument;
use Dom\Node;
use Dom\Text;
use Dom\XPath;
use Phil\TranslationUi\Application\MarkedSegment;
use Phil\TranslationUi\Application\TextMarks;

/**
 * Turns the marks of a page into links to the translation of each text. A text that cannot hold a link — an attribute, the
 * title of the page, an option — is listed at the end of the page instead. No mark is ever left in the result.
 */
final class MarkedHtml
{
    /** What the text asked for starts with, which no text of the content can hold. */
    public const string HIGHLIGHT = '<mark id="phil-translated">';

    /** The elements whose text is not HTML, or is not shown as such. */
    private const string PLAIN = 'script, style, title, textarea, option, noscript, iframe, xmp, noembed, noframes';

    /** The elements that cannot hold a link: it goes after them. */
    private const string CLOSED = 'a, button, summary, label, svg, math, [role="button"], [role="link"], [role="tab"], [role="menuitem"]';

    /** What stands for a bracket of an attribute until the page is written; typed by someone, it is an escaped one too. */
    private const array ESCAPED = ["\u{10FFF3}" => '&lt;', "\u{10FFF4}" => '&gt;'];

    /** @var array<int, int> the segments with a link in the page */
    private array $linked = [];

    /** @var array<int, int> the segments of the texts that hold no link */
    private array $hidden = [];

    /** @var list<int> the segments whose text is not closed yet */
    private array $open = [];

    private ?Element $highlight = null;

    private ?Node $highlightEnd = null;

    /**
     * @param array<int, MarkedSegment>      $segments
     * @param Closure(MarkedSegment): string $url         the address of the translation of a segment
     * @param Closure(string): string        $label       the name of the link to the translation of a text
     * @param string                         $hiddenTitle the title of the list of the texts that hold no link
     * @param string|null                    $highlighted the key of the segment to highlight
     */
    private function __construct(
        private readonly HTMLDocument $document,
        private readonly array $segments,
        private readonly Closure $url,
        private readonly Closure $label,
        private readonly string $hiddenTitle,
        private readonly ?string $highlighted,
    ) {
    }

    /**
     * A page, or a part of one when it has no `<html>`, with the links to its translations.
     *
     * @param array<int, MarkedSegment>      $segments
     * @param Closure(MarkedSegment): string $url
     * @param Closure(string): string        $label
     */
    public static function link(string $html, array $segments, Closure $url, Closure $label, string $hiddenTitle, ?string $highlighted = null): string
    {
        $isPage = 1 === preg_match('/<(?:!doctype|html)\b/i', $html);
        $document = HTMLDocument::createFromString($isPage ? $html : '<!DOCTYPE html><html><head></head><body>'.$html, \LIBXML_NOERROR, 'UTF-8');
        $marked = new self($document, $segments, $url, $label, $hiddenTitle, $highlighted);
        $marked->markTexts();
        $marked->markAttributes();
        $marked->wrapHighlight();
        $marked->listHidden();

        $marked->escapeBrackets();

        return strtr(TextMarks::strip($isPage ? $document->saveHtml() : (string) $document->body?->innerHTML), self::ESCAPED);
    }

    private function markTexts(): void
    {
        $nodes = new XPath($this->document)->query(\sprintf('//text()[contains(., "%s") or contains(., "%s")]', TextMarks::OPEN, TextMarks::CLOSE));

        // The list is copied first: the page changes under it.
        foreach (iterator_to_array($nodes) as $node) {
            $parent = $node->parentElement;

            if (!$node instanceof Text || !$parent instanceof Element) {
                continue;
            }

            if ($parent->closest(self::PLAIN) instanceof Element) {
                $this->markPlain($node);
            } else {
                $this->markText($node, $parent);
            }
        }
    }

    private function markPlain(Text $node): void
    {
        $this->hide($node->data);
        // Whole: a script may hold an address.
        $node->data = TextMarks::strip($node->data);
    }

    private function markText(Text $node, Element $parent): void
    {
        foreach (TextMarks::split($node->data) as $piece) {
            if (\is_string($piece)) {
                $parent->insertBefore($this->document->createTextNode($piece), $node);
            } elseif (false === $piece) {
                $this->close($node, $parent);
            } else {
                $this->open($piece, $node, $parent);
            }
        }

        $node->remove();
    }

    private function open(int $number, Text $node, Element $parent): void
    {
        $this->open[] = $number;
        $segment = $this->segments[$number] ?? null;

        if (!$segment instanceof MarkedSegment) {
            return;
        }

        $this->linked[$number] = $number;
        $closed = $this->outermostClosed($parent);
        $link = $this->newLink($segment, '✎');

        if ($closed instanceof Element) {
            $closed->after($link);
        } else {
            $parent->insertBefore($link, $node);
        }

        if ($segment->key === $this->highlighted && !$this->highlight instanceof Element) {
            $this->highlight = $this->document->createElement('mark');
            $this->highlight->id = 'phil-translated';
            $parent->insertBefore($this->highlight, $node);
        }
    }

    private function close(Text $node, Element $parent): void
    {
        $number = array_pop($this->open);
        $segment = null === $number ? null : $this->segments[$number] ?? null;

        if ($segment instanceof MarkedSegment && $segment->key === $this->highlighted && !$this->highlightEnd instanceof Node) {
            $this->highlightEnd = $this->document->createComment('');
            $parent->insertBefore($this->highlightEnd, $node);
        }
    }

    private function outermostClosed(Element $element): ?Element
    {
        $outermost = null;
        $closed = $element->closest(self::CLOSED);

        while ($closed instanceof Element) {
            $outermost = $closed;
            $closed = $closed->parentElement?->closest(self::CLOSED);
        }

        return $outermost;
    }

    private function markAttributes(): void
    {
        $contains = \sprintf('contains(., "%s")', TextMarks::OPEN);

        foreach (iterator_to_array(new XPath($this->document)->query('//*[@*['.$contains.']]')) as $element) {
            if (!$element instanceof Element) {
                continue;
            }

            foreach ($element->attributes as $attribute) {
                $this->hide($attribute->value);
            }
        }
    }

    /**
     * `Dom` writes the brackets of an attribute as they are. Inside a `<noscript>`, which a browser reads as a text up to
     * its first end tag, the end of an attribute would then be a tag of the page.
     */
    private function escapeBrackets(): void
    {
        [$less, $greater] = array_keys(self::ESCAPED);

        foreach (new XPath($this->document)->query('//@*[contains(., "<") or contains(., ">")]') as $attribute) {
            if ($attribute instanceof Attr) {
                $attribute->value = strtr($attribute->value, ['<' => $less, '>' => $greater]);
            }
        }
    }

    private function hide(string $text): void
    {
        foreach (TextMarks::split($text) as $piece) {
            if (\is_int($piece)) {
                $this->hidden[$piece] = $piece;
            }
        }
    }

    /**
     * Moves the text of the segment to highlight, with the elements inside it, into its `<mark>`.
     */
    private function wrapHighlight(): void
    {
        while ($this->highlight instanceof Element && $this->highlight->nextSibling instanceof Node && $this->highlight->nextSibling !== $this->highlightEnd) {
            $this->highlight->append($this->highlight->nextSibling);
        }

        if ($this->highlightEnd instanceof Node) {
            $this->highlightEnd->parentNode?->removeChild($this->highlightEnd);
        }
    }

    private function listHidden(): void
    {
        $segments = array_intersect_key($this->segments, array_diff_key($this->hidden, $this->linked));

        if ([] === $segments) {
            return;
        }

        $list = $this->document->createElement('ul');

        foreach ($segments as $segment) {
            $item = $this->document->createElement('li');
            $item->append($this->newLink($segment, $segment->excerpt));
            $list->append($item);
        }

        $title = $this->document->createElement('h2');
        $title->id = 'phil-translation-hidden-title';
        $title->textContent = $this->hiddenTitle;

        $aside = $this->document->createElement('aside');
        $aside->className = 'phil-translation-hidden';
        $aside->setAttribute('aria-labelledby', $title->id);
        $aside->append($title, $list);
        $this->document->body?->append($aside);
    }

    private function newLink(MarkedSegment $segment, string $text): Element
    {
        $link = $this->document->createElement('a');
        $link->className = 'phil-translation-mark';
        $link->setAttribute('href', ($this->url)($segment));
        $link->setAttribute('aria-label', ($this->label)($segment->excerpt));
        $link->textContent = $text;

        return $link;
    }
}
