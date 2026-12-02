<?php

declare(strict_types=1);

namespace Phil\GlossaryBundle\Application\Matching;

/**
 * The runs of text of an HTML fragment that may be read for terms, each with its byte offset in the fragment. Only the
 * text between tags is read: never a tag, a comment, the content of `script`, `style`, `textarea`, `title` and the
 * other raw text elements, the content of a skipped element, nor that of an element marked `data-glossary="off"`.
 *
 * The fragment is the application's HTML — an escaped plain text, Markdown already rendered, a sanitised document. At
 * the first `<` that opens what looks like a tag but cannot be read as one, as `<div title="x>`, reading stops: the
 * rest of the fragment is left as it is rather than risk writing inside a tag.
 */
final class HtmlText
{
    /** The elements that never have content, whose start tag opens nothing. */
    private const array VOID = ['area' => true, 'base' => true, 'br' => true, 'col' => true, 'embed' => true, 'hr' => true, 'img' => true, 'input' => true, 'link' => true, 'meta' => true, 'source' => true, 'track' => true, 'wbr' => true];

    /** The elements whose content is raw text, never markup: always skipped, read up to their end tag. */
    private const array RAW = ['script' => true, 'style' => true, 'textarea' => true, 'title' => true, 'xmp' => true, 'iframe' => true, 'noembed' => true, 'noframes' => true, 'noscript' => true, 'plaintext' => true];

    private const string TOKEN = '~\G(?:<!--.*?(?:-->|\z)|<![^>]*+>|<\?[^>]*+>|<(?<close>/?)(?<name>[a-zA-Z][a-zA-Z0-9:-]*+)(?<attrs>(?:[^>"\']++|"[^"]*+"|\'[^\']*+\')*+)>)~s';

    private const string OFF = '~(?:^|[\s/])data-glossary\s*+=\s*+(?:"off"|\'off\'|off(?![^\s/>]))~i';

    /** The element whose content is being skipped, if any. */
    private ?string $skipping = null;

    /** How many of the skipped element are open, nested in each other. */
    private int $depth = 0;

    /**
     * @param array<string, true> $skipped
     */
    private function __construct(
        private readonly string $html,
        private readonly array $skipped,
    ) {
    }

    /**
     * @param array<string, true> $skipped the lowercase names of the elements whose content is not read
     *
     * @return list<array{int, string}> the runs, in order: their offset and their text
     */
    public static function runs(string $html, array $skipped): array
    {
        return new self($html, $skipped)->read();
    }

    /**
     * @return list<array{int, string}>
     */
    private function read(): array
    {
        $runs = [];
        $length = \strlen($this->html);
        $start = 0;
        $position = 0;

        while (false !== ($open = strpos($this->html, '<', $position))) {
            if (1 !== preg_match(self::TOKEN, $this->html, $match, 0, $open)) {
                if (1 === preg_match('~\G</?[a-zA-Z]~', $this->html, $none, 0, $open)) {
                    // What opens a tag but is none: the rest is not read.
                    $length = $open;

                    break;
                }

                $position = $open + 1;

                continue;
            }

            if (null === $this->skipping && $open > $start) {
                $runs[] = [$start, substr($this->html, $start, $open - $start)];
            }

            $end = $open + \strlen($match[0]);
            $start = isset($match['name']) ? $this->tag(strtolower($match['name']), '/' === $match['close'], $match['attrs'], $end) : $end;
            $position = $start;
        }

        if (null === $this->skipping && $length > $start) {
            $runs[] = [$start, substr($this->html, $start, $length - $start)];
        }

        return $runs;
    }

    /**
     * Follows a tag, and returns where reading goes on: after the tag, or at the end tag of a raw text element.
     */
    private function tag(string $name, bool $closing, string $attributes, int $end): int
    {
        // A raw text element opens even when written `<script/>`, as a browser reads it.
        $opens = !$closing && (isset(self::RAW[$name]) || (!isset(self::VOID[$name]) && !str_ends_with(rtrim($attributes), '/')));

        if (null !== $this->skipping) {
            $this->follow($name, $closing, $opens);
        } elseif ($opens && (isset($this->skipped[$name]) || isset(self::RAW[$name]) || 1 === preg_match(self::OFF, $attributes))) {
            $this->skipping = $name;
            $this->depth = 1;
        }

        if (!$opens || !isset(self::RAW[$name])) {
            return $end;
        }

        // The raw text runs to the end tag, which the next turn reads.
        $close = stripos($this->html, '</'.$name, $end);

        return false === $close ? \strlen($this->html) : $close;
    }

    /**
     * Counts the start and end tags of the skipped element, until its own end tag.
     */
    private function follow(string $name, bool $closing, bool $opens): void
    {
        if ($name !== $this->skipping) {
            return;
        }

        if ($closing) {
            --$this->depth;
        } elseif ($opens) {
            ++$this->depth;
        }

        if (0 === $this->depth) {
            $this->skipping = null;
        }
    }
}
