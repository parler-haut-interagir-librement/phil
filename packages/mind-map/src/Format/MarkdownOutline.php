<?php

declare(strict_types=1);

namespace Phil\MindMap\Format;

use Phil\MindMap\Exception\InvalidMindMap;
use Phil\MindMap\MindMap;
use Phil\MindMap\Topic;
use Random\Randomizer;

/**
 * A mind map as a Markdown outline, as Markmap reads it (https://markmap.js.org): headings, then nested list items,
 * each line a topic. A folded topic ends with `<!-- markmap: fold -->`. Markdown has no ids: a map read gets fresh
 * ones.
 *
 * Topics are plain text: a character Markdown would read as markup is written escaped, and a mark read in a file,
 * such as `**`, stays in the text as it is written.
 */
final class MarkdownOutline
{
    private const string FOLD = '<!-- markmap: fold -->';

    private const string FOLD_READ = '/\s*<!--\s*markmap:\s*fold\s*-->\s*$/D';

    private const string HEADING = '/^ {0,3}(#{1,6})(?:[ \t]+(.*?))?(?:[ \t]+#+)?[ \t]*$/D';

    private const string ITEM = '/^( *)(?:[-*+]|\d{1,9}[.)])(?:[ \t]+(.*))?$/D';

    /**
     * Below any list item: a heading's rank is its level, 1 to 6; an item's is 7 plus its indentation.
     */
    private const int ITEM_RANK = 7;

    /**
     * Reads headings and list items, each the child of the nearest line above it of a lower rank: a heading of a
     * lower level, or an item indented less, every heading above every item. The outline's one top line is the root.
     * A line indented under an item continues its text; blank lines are skipped.
     *
     * @param Randomizer|null $randomizer draws the ids; a seeded one makes those of a test foreseeable
     *
     * @throws InvalidMindMap when a line is neither a heading, an item nor the continuation of one, or the outline has
     *                        no single top line
     */
    public static function decode(string $markdown, ?Randomizer $randomizer = null): MindMap
    {
        /** @var list<array{int, Draft}> $open the lines that may still take children, ranks rising */
        $open = [];
        $tops = [];
        $last = null;
        $budget = new TopicBudget();

        foreach (explode("\n", str_replace(["\r\n", "\r"], "\n", Input::check($markdown))) as $index => $line) {
            $line = self::expandTabs($line);
            $number = $index + 1;

            if ('' === trim($line)) {
                continue;
            }

            if (1 === preg_match(self::HEADING, $line, $heading)) {
                [$rank, $text] = [\strlen($heading[1]), $heading[2] ?? ''];
            } elseif (1 === preg_match(self::ITEM, $line, $item)) {
                [$rank, $text] = [self::ITEM_RANK + \strlen($item[1]), $item[2] ?? ''];
            } elseif ($last instanceof Draft && str_starts_with($line, ' ')) {
                $last->text .= self::unescape($line);

                continue;
            } else {
                throw InvalidMindMap::at('line '.$number, 'a line of an outline is a heading or a list item');
            }

            $folded = 1 === preg_match(self::FOLD_READ, $text);
            $draft = new Draft(self::unescape((string) preg_replace(self::FOLD_READ, '', $text)), 'line '.$number, $budget, folded: $folded);

            while ([] !== $open && $open[\count($open) - 1][0] >= $rank) {
                array_pop($open);
            }

            if ([] === $open) {
                $tops[] = $draft;
            } else {
                $open[\count($open) - 1][1]->children[] = $draft;
            }

            $open[] = [$rank, $draft];
            $last = $draft;
        }

        return Draft::mindMap($tops, null, $randomizer);
    }

    /**
     * Writes the root as a heading of level 1 and the topics under it as a list, indented by two spaces a level.
     */
    public static function encode(MindMap $map): string
    {
        $lines = ['# '.self::line($map->root), ''];

        foreach ($map->root->children as $child) {
            self::items($child, 0, $lines);
        }

        return implode("\n", $lines)."\n";
    }

    /**
     * The text as Markdown shows it: the marks of emphasis, code, links, HTML, entities and tables escaped
     * everywhere, at the start what would open a heading or a list, and a `#` at the end, which would close a heading.
     */
    public static function escape(string $text): string
    {
        $text = strtr($text, ['\\' => '\\\\', '`' => '\`', '*' => '\*', '_' => '\_', '[' => '\[', ']' => '\]', '<' => '\<', '>' => '\>', '&' => '\&', '~' => '\~', '|' => '\|']);

        // A backslash before the mark: after the digits of a numbered item, at the very start otherwise.
        if (1 === preg_match('/^\d+(?=[.)])/', $text, $number)) {
            $text = $number[0].'\\'.substr($text, \strlen($number[0]));
        } elseif (\in_array(substr($text, 0, 1), ['#', '+', '-'], true)) {
            $text = '\\'.$text;
        }

        // And before a closing #, which a heading would drop, unless one is there already.
        return str_ends_with($text, '#') && !str_ends_with($text, '\#') ? substr($text, 0, -1).'\#' : $text;
    }

    /**
     * @param list<string> $lines
     *
     * @param-out list<string> $lines
     */
    private static function items(Topic $topic, int $level, array &$lines): void
    {
        $lines[] = str_repeat('  ', $level).'- '.self::line($topic);

        foreach ($topic->children as $child) {
            self::items($child, $level + 1, $lines);
        }
    }

    private static function line(Topic $topic): string
    {
        return self::escape($topic->text).($topic->folded && !$topic->isLeaf() ? ' '.self::FOLD : '');
    }

    /**
     * The backslash escapes of CommonMark and its entity references, read in one pass so that an escaped `&` is
     * never read as the start of an entity.
     */
    private static function unescape(string $text): string
    {
        return (string) preg_replace_callback(
            '/\\\\([!-\/:-@\[-`{-~])|&(?:#[0-9]{1,7}|#[xX][0-9a-fA-F]{1,6}|[A-Za-z][A-Za-z0-9]{1,31});/',
            static fn (array $match): string => '' !== ($match[1] ?? '') ? $match[1] : html_entity_decode($match[0], \ENT_QUOTES | \ENT_HTML5, 'UTF-8'),
            $text,
        );
    }

    /**
     * The tabs that indent a line made spaces, to the next stop of four, as CommonMark counts them.
     */
    private static function expandTabs(string $line): string
    {
        if (1 !== preg_match('/^[ \t]+/', $line, $indent) || !str_contains($indent[0], "\t")) {
            return $line;
        }

        $width = 0;
        foreach (str_split($indent[0]) as $character) {
            $width = "\t" === $character ? intdiv($width, 4) * 4 + 4 : $width + 1;
        }

        return str_repeat(' ', $width).substr($line, \strlen($indent[0]));
    }
}
