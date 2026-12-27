<?php

declare(strict_types=1);

namespace Phil\ContentArchive\Tests\Unit\Fixture;

use Dom\Element;
use Dom\HTMLDocument;
use Dom\HTMLElement;
use Dom\Node;
use Dom\Text;

/**
 * An inline HTML as a reader sees it: each character with the marks it is under, whatever the order of the elements;
 * spaces that follow each other are one, and those at the ends of a line are none.
 */
final class InlineText
{
    private function __construct()
    {
    }

    public static function of(mixed $html): string
    {
        $body = HTMLDocument::createFromString('<!DOCTYPE html><body>'.(\is_string($html) ? $html : ''), \LIBXML_NOERROR, 'UTF-8')->body;
        $text = $body instanceof HTMLElement ? self::read($body, []) : '';

        return trim(preg_replace(['/[ \x{A0}]+/u', '/ ?\n ?/'], [' ', "\n"], $text) ?? '');
    }

    /**
     * @param array<string, true> $marks
     */
    private static function read(Node $node, array $marks): string
    {
        $text = '';

        foreach ($node->childNodes as $child) {
            if ($child instanceof Text) {
                ksort($marks);
                $under = implode('', array_keys($marks));
                $spaces = strtr($child->data, ["\n" => ' ', "\t" => ' ']);
                $text .= '' === $under ? $spaces : (preg_replace('/[^ \x{A0}]/u', '<'.$under.'>$0', $spaces) ?? '');
            } elseif ($child instanceof Element) {
                $tag = strtolower($child->localName);
                $text .= 'br' === $tag ? "\n" : self::read($child, [...$marks, ['strong' => 'b', 'em' => 'i'][$tag] ?? $tag => true]);
            }
        }

        return $text;
    }
}
