<?php

declare(strict_types=1);

namespace Phil\SvgSanitizer\Internal;

use Dom\Element;
use SplObjectStorage;

/**
 * The elements a renderer draws for a kept image once its references are followed: an element draws itself and all it
 * holds, and each reference to a fragment — `href` and `xlink:href` but on `<a>`, `url(#…)` in any attribute — draws
 * the element it names once more, with all that one holds and draws. A `url(#…)` of a `<style>` element may apply to
 * every element of the image, and is counted once for each.
 *
 * The graph is walked without recursion, each element's count kept once found, so that neither a long chain of
 * references nor a reference reused many times costs more than one visit of each element.
 *
 * @internal
 */
final class Instances
{
    private const string XLINK = 'http://www.w3.org/1999/xlink';

    /** The id a `url()` names, after its parenthesis, its spaces and its quote. */
    private const string URL_FRAGMENT = '/url\(\s*["\']?#([^\s"\')]+)/i';

    /** @var array<string, Element> the element each id names: the first that holds it, as `getElementById()` says */
    private array $ids = [];

    /** @var SplObjectStorage<Element, int> the elements drawn for each element already counted */
    private SplObjectStorage $counted;

    public function __construct(
        private readonly int $max,
    ) {
        $this->counted = new SplObjectStorage();
    }

    /**
     * Whether the image draws more elements than the limit, or holds references that lead back to themselves and
     * would draw without end.
     */
    public function exceed(Element $root): bool
    {
        $elements = [$root, ...$root->getElementsByTagName('*')];

        foreach ($elements as $element) {
            $id = $element->getAttribute('id');

            if (null !== $id) {
                $this->ids[$id] ??= $element;
            }
        }

        $drawn = $this->count($root);

        if (null === $drawn) {
            return true;
        }

        foreach ($elements as $element) {
            if ('style' !== $element->localName) {
                continue;
            }

            // Every element is counted once the root is: the root holds them all.
            foreach ($this->targets($element->textContent ?? '') as $target) {
                if (($drawn += $this->counted[$target] * \count($elements)) > $this->max) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * The elements drawn for one element, or `null` when they are more than the limit or never end.
     */
    private function count(Element $start): ?int
    {
        // The walk's stack: each element whose count waits for those it leads to, what it still leads to, and its
        // count so far. An element is put back on the list of the one that leads to it, and read there again once
        // counted. At the bottom, a frame that waits for the first element alone, so that the first is reached as every
        // other one is. An element reached again that is not counted yet is on the stack: a loop.
        /** @var non-empty-list<array{Element, list<Element>, int}> $stack */
        $stack = [[$start, [$start], 0]];
        /** @var SplObjectStorage<Element, null> $reached */
        $reached = new SplObjectStorage();

        // Each frame is taken off the stack while it is read, and put back, so that its list is never shared and
        // shortened in place.
        while ([] !== $stack) {
            [$element, $pending, $count] = array_pop($stack);
            $next = array_pop($pending);

            if (null === $next) {
                $this->counted[$element] = $count;

                continue;
            }

            if ($this->counted->offsetExists($next)) {
                $stack[] = [$element, $pending, $count += $this->counted[$next]];

                if ($count > $this->max) {
                    return null;
                }

                continue;
            }

            if ($reached->offsetExists($next)) {
                return null;
            }

            $reached->offsetSet($next);
            $pending[] = $next;
            $stack[] = [$element, $pending, $count];
            $stack[] = [$next, $this->edges($next), 1];
        }

        return $this->counted[$start];
    }

    /**
     * What an element draws besides itself: the elements it holds, then those its references name.
     *
     * @return list<Element>
     */
    private function edges(Element $element): array
    {
        $edges = [];

        foreach ($element->childNodes as $child) {
            if ($child instanceof Element) {
                $edges[] = $child;
            }
        }

        // A link of `<a>` is followed by the reader, and draws nothing.
        if ('a' !== $element->localName) {
            foreach ([$element->getAttribute('href'), $element->getAttributeNS(self::XLINK, 'href')] as $address) {
                if (null !== $address && str_starts_with($address, '#') && isset($this->ids[substr($address, 1)])) {
                    $edges[] = $this->ids[substr($address, 1)];
                }
            }
        }

        foreach ($element->attributes as $attribute) {
            $edges = [...$edges, ...$this->targets($attribute->value)];
        }

        return $edges;
    }

    /**
     * The elements the `url(#…)`s of a value name.
     *
     * @return list<Element>
     */
    private function targets(string $value): array
    {
        preg_match_all(self::URL_FRAGMENT, $value, $matches);
        $targets = [];

        foreach ($matches[1] as $id) {
            if (isset($this->ids[$id])) {
                $targets[] = $this->ids[$id];
            }
        }

        return $targets;
    }
}
