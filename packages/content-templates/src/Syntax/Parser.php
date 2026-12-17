<?php

declare(strict_types=1);

namespace Phil\ContentTemplates\Syntax;

use Phil\ContentTemplates\Exception\InvalidSyntax;
use Phil\ContentTemplates\Path;

/**
 * Reads a body written in the syntax of the templates: `{{ path }}`, `{{#if path}}`, `{{#unless path}}`,
 * `{{#each path}}`, `{{else}}`, the matching `{{/if}}`, `{{/unless}}` and `{{/each}}`, and `{{ "text" }}` for text
 * written as it is, such as `{{ "{{" }}`. Nothing else: no expression, no filter, no call.
 *
 * A block tag alone on its line takes the line with it, so an optional paragraph or list item left out leaves no blank
 * line nor empty bullet behind.
 *
 * @internal
 */
final class Parser
{
    public const int MAX_BYTES = 65_536;

    public const int MAX_TAGS = 1_000;

    public const int MAX_DEPTH = 8;

    private const string TEXT = 'text';

    private const string LITERAL = 'literal';

    private const string VALUE = 'value';

    private const string OPEN = 'open';

    private const string ELSE = 'else';

    private const string CLOSE = 'close';

    private function __construct()
    {
    }

    /**
     * @return list<Node>
     *
     * @throws InvalidSyntax when the body is longer than 64 KiB, is not UTF-8, holds a control character other than a
     *                       line break or a tab, or does not follow the syntax
     */
    public static function parse(string $body): array
    {
        if (\strlen($body) > self::MAX_BYTES || !mb_check_encoding($body, 'UTF-8')) {
            throw InvalidSyntax::at(1, 'the body is longer than 64 KiB or is not UTF-8');
        }

        if (1 === preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $body, $match, \PREG_OFFSET_CAPTURE)) {
            throw InvalidSyntax::at(self::lineAt($body, $match[0][1]), 'the body holds a control character');
        }

        return self::tree(self::trimStandalone(self::tokens($body)));
    }

    /**
     * @return list<array{0: string, 1: string, 2: string, 3: int}> kind, text or block kind, path, line
     */
    private static function tokens(string $body): array
    {
        $tokens = [];
        $offset = 0;
        $tags = 0;

        while (false !== ($open = strpos($body, '{{', $offset))) {
            $line = self::lineAt($body, $open);
            $close = strpos($body, '}}', $open);

            if (false === $close) {
                throw InvalidSyntax::at($line, 'a tag opened by "{{" is never closed by "}}"');
            }

            if (++$tags > self::MAX_TAGS) {
                throw InvalidSyntax::at($line, 'the body holds more than 1 000 tags');
            }

            $tokens[] = [self::TEXT, substr($body, $offset, $open - $offset), '', $line];
            $tokens[] = self::tag(trim(substr($body, $open + 2, $close - $open - 2)), $line);
            $offset = $close + 2;
        }

        $tokens[] = [self::TEXT, substr($body, $offset), '', self::lineAt($body, $offset)];

        return $tokens;
    }

    /**
     * @return array{0: string, 1: string, 2: string, 3: int}
     */
    private static function tag(string $tag, int $line): array
    {
        if (1 === preg_match('/^"([^"\n]*)"$/', $tag, $match)) {
            return [self::LITERAL, $match[1], '', $line];
        }

        if (1 === preg_match('/^#(if|unless|each)[ \t]+('.Path::PATTERN.')$/D', $tag, $match)) {
            return [self::OPEN, $match[1], $match[2], $line];
        }

        if (1 === preg_match('#^/(if|unless|each)$#', $tag, $match)) {
            return [self::CLOSE, $match[1], '', $line];
        }

        if ('else' === $tag) {
            return [self::ELSE, 'else', '', $line];
        }

        if (Path::isValid($tag)) {
            return [self::VALUE, '', $tag, $line];
        }

        throw InvalidSyntax::at($line, \sprintf('"{{%s}}" is not a field, a variable, a block or a quoted text', mb_strimwidth($tag, 0, 40, '…', 'UTF-8')));
    }

    /**
     * Removes the line of each block tag alone on it: the blanks before the tag on its line, and the rest of the line
     * after it with its line break. Decided on the body as written, before any line is removed.
     *
     * @param list<array{0: string, 1: string, 2: string, 3: int}> $tokens
     *
     * @return list<array{0: string, 1: string, 2: string, 3: int}>
     */
    private static function trimStandalone(array $tokens): array
    {
        $last = array_key_last($tokens);
        $starts = [];
        $ends = [];

        foreach ($tokens as $i => [$type]) {
            if (!\in_array($type, [self::OPEN, self::ELSE, self::CLOSE], true)) {
                continue;
            }

            // A tag is never the first nor the last token: a text, maybe empty, stands on each side.
            $before = $tokens[$i - 1][1];
            $after = $tokens[$i + 1][1];
            $tail = array_last(explode("\n", $before));
            $head = explode("\n", $after)[0];

            if ((!str_contains($before, "\n") && 1 !== $i) || (!str_contains($after, "\n") && $last !== $i + 1)
                || '' !== trim($tail, " \t") || '' !== trim($head, " \t\r")) {
                continue;
            }

            $ends[$i - 1] = \strlen($before) - \strlen($tail);
            $starts[$i + 1] = \strlen($head) + 1;
        }

        foreach ($tokens as $i => $token) {
            $start = $starts[$i] ?? 0;
            $tokens[$i][1] = substr($token[1], $start, ($ends[$i] ?? \strlen($token[1])) - $start);
        }

        return $tokens;
    }

    /**
     * @param list<array{0: string, 1: string, 2: string, 3: int}> $tokens
     *
     * @return list<Node>
     */
    private static function tree(array $tokens): array
    {
        /** @var list<Frame> $open */
        $open = [];
        $root = new Frame('if', '', 0);

        foreach ($tokens as [$type, $text, $path, $line]) {
            match ($type) {
                self::OPEN => self::open($open, $text, $path, $line),
                self::ELSE => self::otherwise($open, $line),
                self::CLOSE => self::close($open, $root, $text, $line),
                self::VALUE => self::innermost($open, $root)->add(new Value($path, $line)),
                default => self::innermost($open, $root)->add(new Text($text)),
            };
        }

        $unclosed = array_pop($open);

        if (null !== $unclosed) {
            throw InvalidSyntax::at($unclosed->line, \sprintf('"{{#%s %s}}" is never closed', $unclosed->kind, $unclosed->path));
        }

        return self::merge($root->body);
    }

    /**
     * @param list<Frame> $open
     */
    private static function open(array &$open, string $kind, string $path, int $line): void
    {
        if (\count($open) >= self::MAX_DEPTH) {
            throw InvalidSyntax::at($line, 'blocks nest deeper than 8');
        }

        $open[] = new Frame($kind, $path, $line);
    }

    /**
     * @param list<Frame> $open
     */
    private static function otherwise(array $open, int $line): void
    {
        $frame = $open[\count($open) - 1] ?? null;

        if (null === $frame) {
            throw InvalidSyntax::at($line, '"{{else}}" stands outside a block');
        }

        if ($frame->inElse) {
            throw InvalidSyntax::at($line, 'a block holds a second "{{else}}"');
        }

        $frame->inElse = true;
    }

    /**
     * @param list<Frame> $open
     */
    private static function close(array &$open, Frame $root, string $kind, int $line): void
    {
        $frame = array_pop($open);

        if (null === $frame) {
            throw InvalidSyntax::at($line, \sprintf('"{{/%s}}" closes no block', $kind));
        }

        if ($frame->kind !== $kind) {
            throw InvalidSyntax::at($line, \sprintf('"{{/%s}}" closes the "{{#%s}}" of line %d', $kind, $frame->kind, $frame->line));
        }

        self::innermost($open, $root)->add(new Block($frame->kind, $frame->path, $frame->line, self::merge($frame->body), self::merge($frame->otherwise)));
    }

    /**
     * @param list<Frame> $open
     */
    private static function innermost(array $open, Frame $root): Frame
    {
        return $open[\count($open) - 1] ?? $root;
    }

    /**
     * @param list<Node> $nodes
     *
     * @return list<Node>
     */
    private static function merge(array $nodes): array
    {
        $merged = [];
        $text = '';

        foreach ($nodes as $node) {
            if ($node instanceof Text) {
                $text .= $node->text;

                continue;
            }

            if ('' !== $text) {
                $merged[] = new Text($text);
                $text = '';
            }

            $merged[] = $node;
        }

        if ('' !== $text) {
            $merged[] = new Text($text);
        }

        return $merged;
    }

    private static function lineAt(string $body, int $offset): int
    {
        return substr_count($body, "\n", 0, $offset) + 1;
    }
}
