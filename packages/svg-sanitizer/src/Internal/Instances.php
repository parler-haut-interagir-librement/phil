<?php

declare(strict_types=1);

namespace Phil\SvgSanitizer\Internal;

use Dom\Element;
use Dom\Text;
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
            foreach ($this->targets($this->text($element)) as $target) {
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
        // The walk's stack: each element whose count waits for those it leads to, what it still leads to, in reverse
        // order, and its count so far.
        $path = [$start];
        $pending = [array_reverse($this->edges($start))];
        $counts = [1];
        /** @var SplObjectStorage<Element, true> $open */
        $open = new SplObjectStorage();
        $open[$start] = true;

        while ([] !== $path) {
            $top = \count($path) - 1;
            $next = array_pop($pending[$top]);

            if (null === $next) {
                $element = $path[$top];
                $count = $counts[$top];
                array_pop($path);
                array_pop($pending);
                array_pop($counts);
                $open->offsetUnset($element);
                $this->counted[$element] = $count;

                if ($top > 0 && ($counts[$top - 1] += $count) > $this->max) {
                    return null;
                }

                continue;
            }

            if ($this->counted->offsetExists($next)) {
                if (($counts[$top] += $this->counted[$next]) > $this->max) {
                    return null;
                }

                continue;
            }

            if ($open->offsetExists($next)) {
                return null;
            }

            $open[$next] = true;
            $path[] = $next;
            $pending[] = array_reverse($this->edges($next));
            $counts[] = 1;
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

        return array_values(array_filter(array_map(fn (string $id): ?Element => $this->ids[$id] ?? null, $matches[1])));
    }

    private function text(Element $element): string
    {
        $text = '';

        foreach ($element->childNodes as $child) {
            if ($child instanceof Text) {
                $text .= $child->data;
            }
        }

        return $text;
    }
}
