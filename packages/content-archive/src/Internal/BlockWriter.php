<?php

declare(strict_types=1);

namespace Phil\ContentArchive\Internal;

use Closure;
use Phil\Markup\Reader\Markdown\BlockParser;
use Phil\Ujo\Block;
use Phil\Ujo\Text\PlainText;

/**
 * The blocks of a normalized document written as Markdown.
 *
 * @internal
 */
final readonly class BlockWriter
{
    /** The types whose Markdown nests, and is text past the depth the reader follows. */
    private const array NESTING = ['alert', 'container', 'descriptive', 'list', 'note', 'quote', 'warning', 'wide'];

    private Simplifications $simplified;

    private InlineWriter $inline;

    private ListWriter $list;

    /**
     * @param Closure(string): string $address
     */
    public function __construct(
        private PlainText $plain,
        Closure $address,
    ) {
        $this->simplified = new Simplifications();
        $this->inline = new InlineWriter($address, $this->simplified);
        $this->list = new ListWriter($this->inline, $this->simplified);
    }

    /**
     * @return list<string>
     */
    public function simplified(): array
    {
        return $this->simplified->names();
    }

    /**
     * Blocks separated by a blank line. Of two lists that follow each other, the second takes the other marker, or they
     * would be one.
     *
     * @param int $depth how many blocks that nest hold these
     */
    public function blocks(mixed $blocks, int $depth = 0): string
    {
        $texts = [];
        $other = false;
        $previous = '';

        foreach (\is_array($blocks) ? $blocks : [] as $block) {
            if (!$block instanceof Block) {
                continue;
            }

            $second = 'list' === $block->type && 'list' === $previous && !$other;
            $text = $this->block($block, $second, $depth);

            if ('' !== $text) {
                $texts[] = $text;
                $previous = $block->type;
                $other = $second;
            }
        }

        return implode("\n\n", $texts);
    }

    private function block(Block $block, bool $other, int $depth): string
    {
        $data = $block->data;

        foreach (array_keys($block->tunes) as $tune) {
            if ('anchor' !== $tune || 'header' !== $block->type) {
                $this->simplified->add('tune.'.$tune);
            }
        }

        if ($depth >= BlockParser::MAX_DEPTH && \in_array($block->type, self::NESTING, true)) {
            $this->simplified->add($block->type);

            return $this->escaped($block);
        }

        return match ($block->type) {
            'paragraph' => implode("\n", $this->inline->lines($data['text'] ?? null)),
            'header' => $this->header($block),
            'list' => $this->list->write($data, $other, $depth),
            'quote' => $this->quote($data),
            'warning' => $this->fence('warning', $this->inline->line($data['title'] ?? null), implode("\n", $this->inline->lines($data['message'] ?? null))),
            'delimiter' => $this->delimiter($data),
            'code' => $this->code(self::text($data['code'] ?? null), self::text($data['language'] ?? null)),
            'table' => $this->table($data),
            'image' => $this->image($data),
            'alert' => $this->alert($data),
            'note', 'descriptive' => $this->box($block->type, $data, $depth),
            'wide' => $this->fence('wide', '', $this->blocks($data['blocks'] ?? null, $depth + 1)),
            'container' => $this->fence('{'.implode(' ', array_map(static fn (string $class): string => '.'.$class, self::texts($data['classes'] ?? null))).'}', '', $this->blocks($data['blocks'] ?? null, $depth + 1)),
            'definitionList' => $this->definitions(self::rows($data['items'] ?? null)),
            'footnote' => '[^'.self::text($data['id'] ?? null).']: '.$this->inline->first($data['text'] ?? null),
            'toc' => $this->contents($data),
            'pageBreak' => '\\page',
            'columnBreak' => '\\column',
            default => $this->simpler($block, $depth),
        };
    }

    /**
     * A block Markdown has no form for: a link to its file, its code, the blocks it holds, or its text.
     */
    private function simpler(Block $block, int $depth): string
    {
        $this->simplified->add($block->type);
        $data = $block->data;

        return match ($block->type) {
            'linkTool' => $this->inline->link(self::text(self::map($data['meta'] ?? null)['title'] ?? null), self::text($data['link'] ?? null)),
            'attaches' => $this->file($data),
            'button' => $this->inline->link(self::text($data['text'] ?? null), self::text($data['link'] ?? null)),
            'embed' => $this->player($data, self::text($data['source'] ?? null)),
            'video', 'audio' => $this->player($data, self::text(self::rows($data['sources'] ?? null)[0]['url'] ?? null)),
            'gallery' => implode("\n\n", array_map(fn (array $file): string => $this->inline->image('', self::text($file['url'] ?? null), $this->plain->text($file['caption'] ?? null)), self::rows($data['files'] ?? null))),
            'mermaid' => $this->code(self::text($data['code'] ?? null), 'mermaid'),
            'math' => isset($data['latex']) ? $this->code(self::text($data['latex']), 'latex') : $this->escaped($block),
            'raw' => $this->code(self::text($data['html'] ?? null), 'html'),
            'toggle' => self::join($this->inline->strong($data['text'] ?? null), $this->blocks($data['blocks'] ?? null, $depth)),
            'columnFlow' => $this->blocks($data['blocks'] ?? null, $depth),
            'columns' => self::join(...array_map(fn (array $column): string => $this->blocks($column['blocks'] ?? null, $depth), self::rows($data['cols'] ?? null))),
            default => $this->escaped($block),
        };
    }

    /**
     * The plain text of a block, each of its lines kept.
     */
    private function escaped(Block $block): string
    {
        $paragraphs = [];

        $text = preg_replace('/\n{2,}/', "\n\n", trim($this->plain->block($block))) ?? '';

        foreach (explode("\n\n", $text) as $paragraph) {
            $html = implode('<br>', array_map(static fn (string $line): string => htmlspecialchars($line, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8'), explode("\n", $paragraph)));
            $paragraphs[] = implode("\n", $this->inline->lines($html));
        }

        return self::join(...$paragraphs);
    }

    private function header(Block $block): string
    {
        $level = $block->data['level'] ?? 2;
        $anchor = self::text(self::map($block->tune('anchor'))['anchor'] ?? null);

        return str_repeat('#', \is_int($level) ? max(1, min(6, $level)) : 2).' '.$this->inline->line($block->data['text'] ?? null).('' === $anchor ? '' : ' {#'.$anchor.'}');
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private function quote(array $data): string
    {
        $lines = $this->inline->lines($data['text'] ?? null);
        $caption = $this->inline->line($data['caption'] ?? null);

        if ('' !== $caption) {
            $this->simplified->add('quote.caption');
            array_push($lines, '', '— '.$caption);
        }

        if ('center' === ($data['alignment'] ?? 'left')) {
            $this->simplified->add('quote.alignment');
        }

        return implode("\n", array_map(static fn (string $line): string => rtrim('> '.$line, ' '), $lines));
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private function delimiter(array $data): string
    {
        if ([] !== $data) {
            $this->simplified->add('delimiter.style');
        }

        return '***';
    }

    private function code(string $code, string $language): string
    {
        $code = str_replace(["\r\n", "\r"], "\n", $code);

        // The reader turns the tabs that indent a line into spaces, in code too.
        if (1 === preg_match('/^ *\t/m', $code)) {
            $this->simplified->add('code.tabs');
        }

        preg_match_all('/^[ \t]*(`{3,})/m', $code, $runs);
        $fence = str_repeat('`', max([3, ...array_map(static fn (string $run): int => 1 + \strlen($run), $runs[1])]));

        return $fence.$language."\n".$code."\n".$fence;
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private function table(array $data): string
    {
        $rows = [];

        foreach (self::rows($data['content'] ?? null) as $row) {
            $rows[] = array_map($this->cell(...), array_values($row));
        }

        if ([] === $rows) {
            return '';
        }

        $width = max(array_map(\count(...), $rows));

        if (true !== ($data['withHeadings'] ?? false)) {
            // A table of Markdown has a heading row: this one has none, and gets an empty one.
            $this->simplified->add('table.withoutHeadings');
            array_unshift($rows, array_fill(0, $width, ''));
        }

        foreach (['stretched', 'caption', 'align'] as $part) {
            if (!\in_array($data[$part] ?? null, [null, false, '', []], true)) {
                $this->simplified->add('table.'.$part);
            }
        }

        $lines = array_map(static fn (array $row): string => '| '.implode(' | ', array_pad($row, $width, '')).' |', $rows);
        array_splice($lines, 1, 0, ['|'.str_repeat(' --- |', $width)]);

        return self::join($this->inline->first($data['caption'] ?? null), implode("\n", $lines));
    }

    private function cell(mixed $cell): string
    {
        if (\is_array($cell)) {
            foreach (array_keys($cell) as $part) {
                if ('text' !== $part) {
                    $this->simplified->add('table.'.$part);
                }
            }

            $cell = $cell['text'] ?? null;
        }

        return $this->inline->line($cell, true);
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private function image(array $data): string
    {
        $file = self::map($data['file'] ?? null);
        $caption = self::text($data['caption'] ?? null);

        foreach (['withBorder', 'withBackground', 'stretched', 'unsplash'] as $part) {
            if (false !== ($data[$part] ?? false)) {
                $this->simplified->add('image.'.$part);
            }
        }

        if (\count($file) > 1) {
            $this->simplified->add('image.file');
        }

        if (str_contains($caption, '<')) {
            $this->simplified->add('image.caption');
        }

        return $this->inline->image(self::text($data['alt'] ?? null), self::text($file['url'] ?? null), $this->plain->text($caption));
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private function alert(array $data): string
    {
        $type = self::text($data['type'] ?? null);

        // `::: warning` is the block of a warning.
        if ('warning' === $type || 'left' !== ($data['align'] ?? 'left')) {
            $this->simplified->add('alert');
        }

        return $this->fence('' === $type ? 'info' : $type, '', implode("\n", $this->inline->lines($data['text'] ?? null)));
    }

    /**
     * A note without a title takes for one the heading it starts with, once read.
     *
     * @param array<array-key, mixed> $data
     */
    private function box(string $type, array $data, int $depth): string
    {
        $title = $this->inline->line($data['title'] ?? null);
        $first = self::map($data['blocks'] ?? null)[0] ?? null;

        if ('' === $title && $first instanceof Block && 'header' === $first->type) {
            $this->simplified->add($type.'.title');
        }

        return $this->fence($type, $title, $this->blocks($data['blocks'] ?? null, $depth + 1));
    }

    /**
     * The reader ends a `:::` block at the first `:::` that closes it, one in a code block included: a content where they
     * do not pair is written without its block.
     */
    private function fence(string $name, string $title, string $content): string
    {
        $open = 0;

        foreach (explode("\n", $content) as $line) {
            $line = trim($line);
            $open += str_starts_with($line, ':::') ? ('' === ltrim($line, ':') ? -1 : 1) : 0;

            if ($open < 0) {
                break;
            }
        }

        if (0 !== $open) {
            $this->simplified->add('code.colons');

            return self::join($title, $content);
        }

        return '::: '.$name.('' === $title ? '' : ' '.$title)."\n\n".('' === $content ? '' : $content."\n\n").':::';
    }

    /**
     * @param list<array<array-key, mixed>> $items
     */
    private function definitions(array $items): string
    {
        $texts = [];

        foreach ($items as $item) {
            $lines = [$this->inline->first($item['term'] ?? null)];

            foreach (\is_array($item['definitions'] ?? null) ? $item['definitions'] : [] as $definition) {
                $lines[] = ': '.$this->inline->line($definition);
            }

            $texts[] = implode("\n", $lines);
        }

        return implode("\n\n", $texts);
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private function contents(array $data): string
    {
        if ('' !== ($data['title'] ?? '') || 3 !== ($data['depth'] ?? 3) || true === ($data['wide'] ?? false)) {
            $this->simplified->add('toc');
        }

        return '[TOC]';
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private function file(array $data): string
    {
        $file = self::map($data['file'] ?? null);
        $title = self::text($data['title'] ?? null);

        return $this->inline->link('' === $title ? self::text($file['name'] ?? null) : $title, self::text($file['url'] ?? null));
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private function player(array $data, string $url): string
    {
        $title = self::text($data['title'] ?? null);

        return $this->inline->link('' === $title ? $this->plain->text($data['caption'] ?? null) : $title, $url);
    }

    private static function join(string ...$parts): string
    {
        return implode("\n\n", array_filter($parts, static fn (string $part): bool => '' !== $part));
    }

    private static function text(mixed $value): string
    {
        return \is_string($value) ? $value : '';
    }

    /**
     * @return list<string>
     */
    private static function texts(mixed $value): array
    {
        return \is_array($value) ? array_values(array_filter($value, \is_string(...))) : [];
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function map(mixed $value): array
    {
        return \is_array($value) ? $value : [];
    }

    /**
     * @return list<array<array-key, mixed>>
     */
    private static function rows(mixed $value): array
    {
        return \is_array($value) ? array_values(array_filter($value, \is_array(...))) : [];
    }
}
