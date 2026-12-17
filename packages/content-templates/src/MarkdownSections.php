<?php

declare(strict_types=1);

namespace Phil\ContentTemplates;

use Phil\ContentTemplates\Exception\InvalidFill;
use Phil\ContentTemplates\Exception\UnknownSection;

/**
 * The sections of a Markdown document, to replace one with a filled template. A section starts at its heading and
 * stops before the next heading of the same level or higher; its subheadings belong to it. Only ATX headings
 * (`## Title`) outside fenced code blocks count, and the first heading of the text asked for is the one used.
 */
final class MarkdownSections
{
    public const int MAX_BYTES = 1_048_576;

    private const string HEADING = '/^ {0,3}(#{1,6})(?:[ \t]+(.*?))?(?:[ \t]+#+)?[ \t]*$/D';

    private const string FENCE = '/^ {0,3}(`{3,}|~{3,})/';

    private const string CLOSING = '/^ {0,3}(`{3,}|~{3,})[ \t]*$/';

    /**
     * @throws InvalidFill    when the document is longer than 1 MiB
     * @throws UnknownSection when the document holds no such heading
     */
    public function preview(string $document, string $heading): SectionPreview
    {
        [, $section] = $this->locate($document, $heading);

        return new SectionPreview(trim($heading), $section['level'], $section['subheadings'], $section['next']);
    }

    /**
     * The document with the text of the section — its subheadings included — replaced by the content, the heading kept,
     * and a blank line before the next heading.
     *
     * @throws InvalidFill    when the document is longer than 1 MiB
     * @throws UnknownSection when the document holds no such heading
     */
    public function replace(string $document, string $heading, string $content): string
    {
        [$lines, $section] = $this->locate($document, $heading);

        $heading = rtrim($lines[$section['start']], "\r\n")."\n";
        $body = '' === trim($content) ? '' : "\n".trim($content, "\r\n")."\n";
        $after = \array_slice($lines, $section['end']);

        return implode('', \array_slice($lines, 0, $section['start'])).$heading.$body.([] === $after ? '' : "\n".implode('', $after));
    }

    /**
     * @return array{0: list<string>, 1: array{start: int, end: int, level: int, subheadings: list<string>, next: ?string}}
     */
    private function locate(string $document, string $heading): array
    {
        if (\strlen($document) > self::MAX_BYTES) {
            throw InvalidFill::because('the document is longer than 1 MiB');
        }

        $wanted = trim($heading);
        $lines = $this->lines($document);
        $fence = null;
        $section = null;

        foreach ($lines as $index => $line) {
            $bare = rtrim($line, "\r\n");

            if (null !== $fence) {
                // A fence closes with the same character, at least as many times, and nothing after it.
                if (1 === preg_match(self::CLOSING, $bare, $match) && str_starts_with($match[1], $fence)) {
                    $fence = null;
                }

                continue;
            }

            if (1 === preg_match(self::FENCE, $bare, $match)) {
                $fence = $match[1];

                continue;
            }

            if (1 !== preg_match(self::HEADING, $bare, $match)) {
                continue;
            }

            $level = \strlen($match[1]);
            $text = $match[2] ?? '';

            if (null === $section) {
                if ($text === $wanted) {
                    $section = ['start' => $index, 'end' => \count($lines), 'level' => $level, 'subheadings' => [], 'next' => null];
                }

                continue;
            }

            if ($level <= $section['level']) {
                $section['end'] = $index;
                $section['next'] = $text;

                break;
            }

            $section['subheadings'][] = $text;
        }

        if (null === $section) {
            throw UnknownSection::of($wanted);
        }

        return [$lines, $section];
    }

    /**
     * The lines of the document, each with its line break.
     *
     * @return list<string>
     */
    private function lines(string $document): array
    {
        $lines = explode("\n", $document);
        $last = array_pop($lines);
        $lines = array_map(static fn (string $line): string => $line."\n", $lines);

        if ('' !== $last) {
            $lines[] = $last;
        }

        return $lines;
    }
}
