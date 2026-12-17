<?php

declare(strict_types=1);

namespace Phil\PdfWatermark\Pdf;

use Phil\PdfWatermark\Exception\UnreadablePdf;

/**
 * A PDF read through its cross-references: classic tables, cross-reference streams and hybrid files, every update
 * followed back through `/Prev`, objects inside object streams included. Objects are read when asked for, once.
 *
 * @internal
 */
final class Document
{
    private const int MAX_SECTIONS = 1024;

    public const int MAX_PAGES = 100_000;

    /** The highest object number, as PDF 1.7 sets it (annex C): the update numbers its objects after the last one. */
    public const int MAX_OBJECT_NUMBER = 8_388_607;

    private const int MAX_TREE_DEPTH = 64;

    /** About 110 MiB of entries kept, each a PHP array of three integers. */
    public const int MAX_ENTRIES = 500_000;

    /** @var array<int, array{int, int, int}> the kind (0 free, 1 at an offset, 2 in an object stream) and its two fields */
    private array $entries = [];

    /** The entries read so far, in every section, kept or not. */
    private int $entriesRead = 0;

    private readonly Dictionary $trailer;

    private bool $xrefStream = false;

    private bool $encrypted = false;

    private readonly int $startxref;

    /** @var array<int, mixed> */
    private array $objects = [];

    /** @var array<int, int> the objects being read, each keyed by itself */
    private array $reading = [];

    /** @var array<int, array{string, array<int, int>, int}> the decoded bytes, the offsets by object and `/First` */
    private array $objectStreams = [];

    private readonly Parser $parser;

    private function __construct(
        string $bytes,
        private readonly int $maxPages,
        private readonly int $maxEntries,
    ) {
        $this->parser = new Parser($bytes, fn (Reference $reference): mixed => $this->resolve($reference));
        $at = strrpos($bytes, 'startxref');
        $offset = false === $at ? null : $this->parser->moveTo($at + 9)->integer();

        if (null === $offset) {
            throw UnreadablePdf::because('it has no startxref.');
        }

        $this->startxref = $offset;
        $this->trailer = $this->readCrossReferences($offset);
    }

    /**
     * @param int $maxPages   the most pages the document may have
     * @param int $maxEntries the most cross-reference entries its sections may give together
     */
    public static function read(string $bytes, int $maxPages = self::MAX_PAGES, int $maxEntries = self::MAX_ENTRIES): self
    {
        if (!str_contains(substr($bytes, 0, 1024), '%PDF-')) {
            throw UnreadablePdf::because('it is not a PDF.');
        }

        return new self($bytes, $maxPages, $maxEntries);
    }

    public function trailer(): Dictionary
    {
        return $this->trailer;
    }

    /**
     * Whether a trailer of any update names an `/Encrypt` dictionary: an update that drops it leaves the objects
     * written before it encrypted.
     */
    public function isEncrypted(): bool
    {
        return $this->encrypted;
    }

    /**
     * Whether the newest cross-reference section is a stream, as an update should keep it.
     */
    public function usesXrefStream(): bool
    {
        return $this->xrefStream;
    }

    /**
     * The offset of the newest cross-reference section, which an update names as `/Prev`.
     */
    public function startxref(): int
    {
        return $this->startxref;
    }

    /**
     * The first object number no object uses.
     */
    public function size(): int
    {
        $size = $this->trailer->get('Size');

        if (\is_int($size) && $size > self::MAX_OBJECT_NUMBER + 1) {
            throw UnreadablePdf::because(\sprintf('it numbers its objects past %d.', self::MAX_OBJECT_NUMBER));
        }

        return max(\is_int($size) ? $size : 0, [] === $this->entries ? 0 : max(array_keys($this->entries)) + 1);
    }

    /**
     * The value a reference points to, followed through references to references; any other value as given.
     * A reference to a missing or free object is `null`, as the PDF syntax reads it.
     */
    public function resolve(mixed $value): mixed
    {
        for ($hops = 0; $value instanceof Reference; ++$hops) {
            if ($hops >= 32) {
                throw UnreadablePdf::because('its references go round in circles.');
            }

            $value = $this->object($value->number);
        }

        return $value;
    }

    public function object(int $number): mixed
    {
        if (\array_key_exists($number, $this->objects)) {
            return $this->objects[$number];
        }

        $entry = $this->entries[$number] ?? null;

        if (null === $entry || 0 === $entry[0]) {
            return null;
        }

        [$kind, $first, $second] = $entry;

        if (isset($this->reading[$number])) {
            throw UnreadablePdf::because(\sprintf('object %d needs itself to be read.', $number));
        }

        $this->reading[$number] = $number;

        try {
            $value = 1 === $kind ? $this->atOffset($number, $first) : $this->inObjectStream($number, $first, $second);
        } finally {
            unset($this->reading[$number]);
        }

        return $this->objects[$number] = $value;
    }

    /**
     * The pages, in order, each with what it inherits from the page tree.
     *
     * @return list<Page>
     */
    public function pages(): array
    {
        $root = $this->resolve($this->trailer->get('Root'));
        $tree = $root instanceof Dictionary ? $root->get('Pages') : null;

        if (!$tree instanceof Reference) {
            throw UnreadablePdf::because('it has no page tree.');
        }

        $pages = [];
        $seen = [];
        $this->collect($tree, new Dictionary(), 0, $pages, $seen);

        return $pages;
    }

    /**
     * @param list<Page>      $pages
     * @param array<int, int> $seen  the nodes met, each keyed by itself
     */
    private function collect(Reference $node, Dictionary $inherited, int $depth, array &$pages, array &$seen): void
    {
        if ($depth > self::MAX_TREE_DEPTH || isset($seen[$node->number])) {
            throw UnreadablePdf::because('its page tree goes round in circles or too deep.');
        }

        $seen[$node->number] = $node->number;
        $dictionary = $this->object($node->number);

        if (!$dictionary instanceof Dictionary) {
            throw UnreadablePdf::because(\sprintf('object %d of the page tree is not a dictionary.', $node->number));
        }

        foreach (Page::INHERITED as $key) {
            if ($dictionary->has($key)) {
                $inherited = $inherited->with($key, $dictionary->get($key));
            }
        }

        $kids = $this->resolve($dictionary->get('Kids'));

        // A node without its /Type, as some writers leave it, is a page when it has no kids.
        if ($dictionary->is('Type', 'Page') || (!$dictionary->is('Type', 'Pages') && !\is_array($kids))) {
            if (\count($pages) >= $this->maxPages) {
                throw UnreadablePdf::because(\sprintf('it has more than %d pages.', $this->maxPages));
            }

            $pages[] = new Page($node, $dictionary, $inherited);

            return;
        }

        if (!\is_array($kids)) {
            throw UnreadablePdf::because('a node of its page tree has no kids.');
        }

        foreach ($kids as $kid) {
            if (!$kid instanceof Reference) {
                throw UnreadablePdf::because('its page tree names a page that is not an indirect object.');
            }

            $this->collect($kid, $inherited, $depth + 1, $pages, $seen);
        }
    }

    private function atOffset(int $number, int $offset): mixed
    {
        [$found, , $value] = $this->parser->indirect($offset);

        if ($found !== $number) {
            throw UnreadablePdf::because(\sprintf('object %d is not at the offset its cross-reference gives.', $number));
        }

        return $value;
    }

    private function inObjectStream(int $number, int $container, int $index): mixed
    {
        if (!isset($this->objectStreams[$container])) {
            if (isset($this->entries[$container]) && 2 === $this->entries[$container][0]) {
                throw UnreadablePdf::because('an object stream is inside another one.');
            }

            $stream = $this->object($container);

            if (!$stream instanceof Stream || !\is_int($count = $stream->dictionary->get('N')) || !\is_int($first = $stream->dictionary->get('First'))) {
                throw UnreadablePdf::because(\sprintf('object %d is not an object stream.', $container));
            }

            $decoded = Filters::decode($stream);
            $header = new Parser($decoded);
            $offsets = [];

            for ($i = 0; $i < $count; ++$i) {
                $object = $header->integer();
                $relative = $header->integer();

                if (null === $object || null === $relative) {
                    throw UnreadablePdf::because(\sprintf('object stream %d has a damaged header.', $container));
                }

                $offsets[$object] = $relative;
            }

            $this->objectStreams[$container] = [$decoded, $offsets, $first];
        }

        [$decoded, $offsets, $first] = $this->objectStreams[$container];

        if (!isset($offsets[$number])) {
            throw UnreadablePdf::because(\sprintf('object %d is not in object stream %d at index %d.', $number, $container, $index));
        }

        return new Parser($decoded)->moveTo($first + $offsets[$number])->value();
    }

    /**
     * Reads every section from the newest, and returns the newest trailer.
     */
    private function readCrossReferences(int $offset): Dictionary
    {
        $visited = [];
        $newest = null;

        do {
            if (isset($visited[$offset]) || \count($visited) >= self::MAX_SECTIONS) {
                throw UnreadablePdf::because('its cross-reference sections go round in circles.');
            }

            $visited[$offset] = $offset;
            $trailer = $this->parser->moveTo($offset)->keyword('xref') ? $this->table() : $this->xrefStream($offset, !$newest instanceof Dictionary);
            $newest ??= $trailer;
            $this->encrypted = $this->encrypted || $trailer->has('Encrypt');
            $hybrid = $trailer->get('XRefStm');

            if (\is_int($hybrid) && !isset($visited[$hybrid])) {
                $visited[$hybrid] = $hybrid;
                // The stream is read first, whatever is known already: it adds the entries of the section.
                $this->encrypted = $this->xrefStream($hybrid, false)->has('Encrypt') || $this->encrypted;
            }

            $previous = $trailer->get('Prev');
            $offset = \is_int($previous) ? $previous : null;
        } while (null !== $offset);

        return $newest;
    }

    private function table(): Dictionary
    {
        $parser = $this->parser;

        while (!$parser->keyword('trailer')) {
            $start = $parser->integer();
            $count = $parser->integer();

            if (null === $start || null === $count) {
                throw UnreadablePdf::because('a cross-reference table is damaged.');
            }

            $this->spendEntries($count);
            $this->numbered($start, $count);

            for ($i = 0; $i < $count; ++$i) {
                $offset = $parser->integer();
                $generation = $parser->integer();
                $kind = $parser->keyword('n') ? 1 : ($parser->keyword('f') ? 0 : null);

                if (\in_array(null, [$offset, $generation, $kind], true)) {
                    throw UnreadablePdf::because('a cross-reference table is damaged.');
                }

                $this->entries[$start + $i] ??= [$kind, $offset, $generation];
            }
        }

        $trailer = $parser->value();

        if (!$trailer instanceof Dictionary) {
            throw UnreadablePdf::because('its trailer is not a dictionary.');
        }

        return $trailer;
    }

    private function xrefStream(int $offset, bool $newest): Dictionary
    {
        [, , $stream] = $this->parser->indirect($offset);

        if (!$stream instanceof Stream || !$stream->dictionary->is('Type', 'XRef')) {
            throw UnreadablePdf::because(\sprintf('no cross-reference starts at offset %d.', $offset));
        }

        $widths = $stream->dictionary->get('W');

        if (!\is_array($widths) || 3 !== \count($widths) || array_any($widths, static fn (mixed $width): bool => !\is_int($width) || $width < 0 || $width > 8)) {
            throw UnreadablePdf::because('a cross-reference stream has damaged widths.');
        }

        /** @var array{int, int, int} $widths */
        $row = array_sum($widths);
        $data = Filters::decode($stream);
        $size = $stream->dictionary->get('Size');
        $index = $stream->dictionary->get('Index') ?? [0, $size];

        if (0 === $row || !\is_array($index) || 1 === \count($index) % 2) {
            throw UnreadablePdf::because('a cross-reference stream has damaged rows.');
        }

        $position = 0;

        foreach (array_chunk($index, 2) as [$start, $count]) {
            if (!\is_int($start) || !\is_int($count) || $start < 0 || $count < 0 || $position + $count * $row > \strlen($data)) {
                throw UnreadablePdf::because('a cross-reference stream has damaged rows.');
            }

            $this->spendEntries($count);
            $this->numbered($start, $count);

            for ($i = 0; $i < $count; ++$i, $position += $row) {
                $kind = 0 === $widths[0] ? 1 : $this->field($data, $position, $widths[0]);
                $first = $this->field($data, $position + $widths[0], $widths[1]);
                $second = $this->field($data, $position + $widths[0] + $widths[1], $widths[2]);

                if (\in_array($kind, [0, 1, 2], true)) {
                    $this->entries[$start + $i] ??= [$kind, $first, $second];
                }
            }
        }

        if ($newest) {
            $this->xrefStream = true;
        }

        return $stream->dictionary;
    }

    /**
     * Counts a subsection's entries before any is kept: the limits on inflation and pages bound bytes and pages, not
     * the entries a file of one-byte rows or of many updates gives.
     */
    private function spendEntries(int $count): void
    {
        if ($count > $this->maxEntries - $this->entriesRead) {
            throw UnreadablePdf::because(\sprintf('it has more than %d cross-reference entries.', $this->maxEntries));
        }

        $this->entriesRead += $count;
    }

    private function numbered(int $start, int $count): void
    {
        if ($start > self::MAX_OBJECT_NUMBER + 1 - $count) {
            throw UnreadablePdf::because(\sprintf('it numbers its objects past %d.', self::MAX_OBJECT_NUMBER));
        }
    }

    private function field(string $data, int $position, int $width): int
    {
        $value = 0;

        for ($i = 0; $i < $width; ++$i) {
            $value = ($value << 8) | \ord($data[$position + $i]);
        }

        return $value;
    }
}
