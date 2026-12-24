<?php

declare(strict_types=1);

namespace Phil\LinkChecker\Extraction;

use Dom\Element;
use Dom\Node;
use Dom\Text;

/**
 * The words a reader sees for the links of one content, read once for each element and within a budget. Links nest — an
 * `object` or a `table` keeps a link open inside another —, so the same text is read again for each link around it.
 *
 * The budget is spent by one for each node read, and by one for each byte of text. Once it is exhausted, a label is
 * empty and says nothing.
 *
 * @internal
 */
final class LinkLabels
{
    public private(set) bool $exhausted = false;

    private ?Element $element = null;

    private string $label = '';

    public function __construct(
        private int $budget,
    ) {
    }

    /**
     * The text of a link, or the alternative text of its image; the alternative text or the title of an image or a
     * frame; the `rel` of a `link` element.
     */
    public function of(Element $element): string
    {
        if ($element !== $this->element) {
            $this->element = $element;
            $this->label = self::clean(match ($element->localName) {
                'a' => $this->linkText($element),
                'link' => $this->spent((string) $element->getAttribute('rel')),
                default => $this->spent((string) ($element->getAttribute('alt') ?? $element->getAttribute('title'))),
            });
        }

        return $this->label;
    }

    /**
     * The text on one line: whitespace and control characters collapsed to single spaces, cut to `Link::MAX_TEXT`
     * characters.
     */
    public static function clean(string $text): string
    {
        $text = trim((string) preg_replace('/[\s\p{C}]+/u', ' ', $text));

        return mb_strlen($text) > Link::MAX_TEXT ? mb_substr($text, 0, Link::MAX_TEXT - 1).'…' : $text;
    }

    /**
     * The text of the element, or the alternative text of its first image that has one, or its title, in one walk.
     */
    private function linkText(Element $element): string
    {
        $text = '';
        $alternative = null;

        for ($node = $element->firstChild; $node instanceof Node && !$this->exhausted; $node = $this->after($node, $element)) {
            $this->spend(1);

            if ($node instanceof Text) {
                $text .= $this->spent($node->data);
            } elseif (null === $alternative && $node instanceof Element && 'img' === $node->localName) {
                $alternative = $node->getAttribute('alt');
            }
        }

        $text = trim($text);

        return '' !== $text ? $text : $this->spent((string) ($alternative ?? $element->getAttribute('title')));
    }

    /**
     * The node that follows in document order inside the root, null after the last one.
     */
    private function after(Node $node, Element $root): ?Node
    {
        if ($node->firstChild instanceof Node) {
            return $node->firstChild;
        }

        while (!$node->nextSibling instanceof Node) {
            $node = $node->parentNode;

            if (!$node instanceof Node || $node === $root) {
                return null;
            }
        }

        return $node->nextSibling;
    }

    private function spent(string $text): string
    {
        $this->spend(\strlen($text));

        return $this->exhausted ? '' : $text;
    }

    private function spend(int $cost): void
    {
        $this->budget -= $cost;
        $this->exhausted = $this->budget < 0;
    }
}
