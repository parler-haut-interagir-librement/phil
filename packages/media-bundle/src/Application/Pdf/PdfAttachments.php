<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Application\Pdf;

/**
 * The files a PDF document carries inside it, listed before it is published: a spreadsheet of names or a draft left
 * attached to a poster leaves with every copy of it.
 *
 * Every file specification that embeds a file (`/EF`) is listed, wherever it is — the `EmbeddedFiles` tree, a
 * `FileAttachment` annotation, a portfolio —, read in the file as it is and in its compressed object streams: a file
 * removed by an incremental update is still in the bytes, and is listed too. Two files of the same name are two entries,
 * each marked as a duplicate. The name is `/UF`, or `/F`, then nothing; the size is the `/Params /Size` of the embedded
 * stream when it states one.
 *
 * The list is not `complete` when the document is encrypted — the names are then unreadable —, when an object stream
 * cannot be decoded, or when the reading stops at its limits: such a document cannot be said to carry nothing.
 */
final readonly class PdfAttachments
{
    /** The most bytes of object streams decoded. */
    public const int MAX_DECODED = 16_777_216;

    /** The most file specifications listed. */
    public const int MAX_FILES = 1000;

    /** The longest name or description kept, in characters. */
    public const int MAX_TEXT = 255;

    /**
     * @param list<PdfAttachment> $files
     */
    public function __construct(
        public array $files,
        public bool $complete,
    ) {
    }

    /**
     * The attachments of a PDF document; a file that is not one carries none, completely.
     */
    public static function of(string $pdf): self
    {
        if (!str_contains(substr($pdf, 0, 1024), '%PDF-')) {
            return new self([], true);
        }

        $encrypted = 1 === preg_match('{/Encrypt\s*(?:<<|\d+\s+\d+\s+R)}', $pdf);
        [$bodies, $complete] = self::bodies($pdf);
        $found = [];

        foreach ($bodies as $body) {
            foreach (self::specifications($body) as $specification) {
                if (self::MAX_FILES === \count($found)) {
                    $complete = false;

                    break 2;
                }

                $found[] = $specification;
            }
        }

        $names = [];

        foreach ($found as [$name]) {
            $key = mb_strtolower($encrypted ? '' : $name);
            $names[$key] = ($names[$key] ?? 0) + 1;
        }

        $files = [];

        foreach ($found as [$name, $description, $stream]) {
            $name = $encrypted ? '' : $name;
            $files[] = new PdfAttachment($name, $encrypted ? null : $description, self::size($pdf, $stream), '' !== $name && $names[mb_strtolower($name)] > 1);
        }

        return new self($files, $complete && !$encrypted);
    }

    /**
     * The names that more than one attachment bears, each once, in the order of their first entry.
     *
     * @return list<string>
     */
    public function duplicates(): array
    {
        $names = [];

        foreach ($this->files as $file) {
            if ($file->duplicate) {
                $names[mb_strtolower($file->name)] ??= $file->name;
            }
        }

        return array_values($names);
    }

    /**
     * The file, then the content of each of its object streams.
     *
     * @return array{list<string>, bool}
     */
    private static function bodies(string $pdf): array
    {
        $bodies = [$pdf];
        $complete = true;
        $decoded = 0;
        $offset = 0;

        while (1 === preg_match('{>>\s*stream\r?\n}', $pdf, $match, \PREG_OFFSET_CAPTURE, $offset)) {
            $close = $match[0][1];
            $start = $close + \strlen($match[0][0]);
            $offset = $start;
            $dictionary = PdfSyntax::dictionaryEndingAt($pdf, $close + 2);

            // An object stream without a filter is read with the file itself.
            if (null === $dictionary || 1 !== preg_match('{/Type\s*/ObjStm(?![A-Za-z0-9])}', $dictionary) || 1 !== preg_match('{/Filter(?![A-Za-z0-9])}', $dictionary)) {
                continue;
            }

            $length = 1 === preg_match('{/Length\s+(\d+)(?!\s+\d+\s+R)}', $dictionary, $direct) ? (int) $direct[1] : null;
            $end = strpos($pdf, 'endstream', $start);
            $data = substr($pdf, $start, $length ?? (false === $end ? 0 : $end - $start));
            $content = self::decode($data, $dictionary, self::MAX_DECODED - $decoded);

            if (null === $content) {
                $complete = false;

                continue;
            }

            $decoded += \strlen($content);
            $bodies[] = $content;
        }

        return [$bodies, $complete];
    }

    /**
     * The bytes of an object stream, inflated; `null` for another filter or a chain of them, data that does not inflate,
     * or more than the bytes left.
     */
    private static function decode(string $data, string $dictionary, int $left): ?string
    {
        if (1 !== preg_match('{/Filter\s*(?:\[\s*)?/FlateDecode\s*\]?\s*(?:/(?!FlateDecode)|>>|$)}', $dictionary) || 1 === preg_match('{/Filter\s*\[\s*/[A-Za-z0-9]+\s*/}', $dictionary)) {
            return null;
        }

        $inflated = @zlib_decode($data, $left + 1);

        return \is_string($inflated) && \strlen($inflated) <= $left ? $inflated : null;
    }

    /**
     * Each file specification of a body that embeds a file: its name, its description, and the object of its stream.
     *
     * @return list<array{string, string|null, int|null}>
     */
    private static function specifications(string $body): array
    {
        $specifications = [];
        $seen = [];
        $offset = 0;

        while (1 === preg_match('{/EF\s*(?:<<|\d+\s+\d+\s+R)}', $body, $match, \PREG_OFFSET_CAPTURE, $offset)) {
            $at = $match[0][1];
            $offset = $at + 3;
            $start = PdfSyntax::opening($body, $at);
            $dictionary = null === $start ? null : PdfSyntax::dictionaryFrom($body, $start);

            if (null === $dictionary || isset($seen[$start])) {
                continue;
            }

            $seen[$start] = true;
            $values = PdfSyntax::values($dictionary);
            $stream = 1 === preg_match('{/EF\s*<<.*?/(?:UF|F)\s+(\d+)\s+\d+\s+R}s', $dictionary, $reference) ? (int) $reference[1] : null;
            $specifications[] = [PdfSyntax::text($values['UF'] ?? $values['F'] ?? ''), isset($values['Desc']) ? PdfSyntax::text($values['Desc']) : null, $stream];
        }

        return $specifications;
    }

    /**
     * The declared size of an embedded file stream, from its object in the file as it is (a stream is never in an
     * object stream); the last definition of the object wins, as an incremental update does.
     */
    private static function size(string $pdf, ?int $object): ?int
    {
        if (null === $object || 0 === preg_match_all('{(?<![0-9])'.$object.'\s+\d+\s+obj\s*(?=<<)}', $pdf, $matches, \PREG_OFFSET_CAPTURE)) {
            return null;
        }

        $last = $matches[0][\count($matches[0]) - 1];
        $dictionary = PdfSyntax::dictionaryFrom($pdf, $last[1] + \strlen($last[0]));

        return null !== $dictionary && 1 === preg_match('{/Params\s*<<[^>]*?/Size\s+(\d{1,18})(?![0-9])}', $dictionary, $size) ? (int) $size[1] : null;
    }
}
