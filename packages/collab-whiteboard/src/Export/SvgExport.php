<?php

declare(strict_types=1);

namespace Phil\CollabWhiteboard\Export;

use Dom\DocumentType;
use Dom\Element;
use Dom\XMLDocument;
use DOMException;
use JsonException;
use Phil\CollabWhiteboard\Exception\InvalidWhiteboard;
use Phil\CollabWhiteboard\Limits;
use Phil\CollabWhiteboard\Point;
use Phil\CollabWhiteboard\Scene;
use Phil\CollabWhiteboard\Stroke;
use Phil\CollabWhiteboard\StrokeKind;
use Phil\CollabWhiteboard\WhiteboardFile;
use Phil\JsonCanvas\Edge;
use Phil\JsonCanvas\EdgeEnd;
use Phil\JsonCanvas\Node\FileNode;
use Phil\JsonCanvas\Node\GroupNode;
use Phil\JsonCanvas\Node\LinkNode;
use Phil\JsonCanvas\Node\Node;
use Phil\JsonCanvas\Node\TextNode;
use Phil\JsonCanvas\Node\UnknownNode;
use Phil\JsonCanvas\Rectangle;
use Phil\JsonCanvas\Side;
use Phil\SvgSanitizer\Policy;
use Phil\SvgSanitizer\SvgSanitizer;

/**
 * Draws a board as an SVG image that carries the board itself: the image opens anywhere, and imported back it gives
 * the board as it was, ink and cards. The image goes through phil/svg-sanitizer before it is returned, so that it is
 * safe to serve under the policy of content from people.
 */
final readonly class SvgExport
{
    /** The margin around the board, in its units. */
    private const int MARGIN = 20;

    private const int FONT_SIZE = 16;

    /** What XML 1.0 refuses, each replaced by U+FFFD. */
    private const array UNPRINTABLE = ["\x00" => "\u{FFFD}", "\x01" => "\u{FFFD}", "\x02" => "\u{FFFD}", "\x03" => "\u{FFFD}", "\x04" => "\u{FFFD}", "\x05" => "\u{FFFD}", "\x06" => "\u{FFFD}", "\x07" => "\u{FFFD}", "\x08" => "\u{FFFD}", "\x0B" => "\u{FFFD}", "\x0C" => "\u{FFFD}", "\x0E" => "\u{FFFD}", "\x0F" => "\u{FFFD}", "\x10" => "\u{FFFD}", "\x11" => "\u{FFFD}", "\x12" => "\u{FFFD}", "\x13" => "\u{FFFD}", "\x14" => "\u{FFFD}", "\x15" => "\u{FFFD}", "\x16" => "\u{FFFD}", "\x17" => "\u{FFFD}", "\x18" => "\u{FFFD}", "\x19" => "\u{FFFD}", "\x1A" => "\u{FFFD}", "\x1B" => "\u{FFFD}", "\x1C" => "\u{FFFD}", "\x1D" => "\u{FFFD}", "\x1E" => "\u{FFFD}", "\x1F" => "\u{FFFD}", "\u{FFFE}" => "\u{FFFD}", "\u{FFFF}" => "\u{FFFD}"];

    /** The lines of a card drawn at most: a longer text overflows its card anyway. */
    private const int MAX_LINES = 200;

    public function __construct(
        private Palette $palette = new Palette(),
        private Limits $limits = new Limits(),
    ) {
    }

    /**
     * @throws InvalidWhiteboard when a text of the board is not UTF-8
     */
    public function export(Scene $scene): string
    {
        $writer = new SvgWriter();
        $svg = $writer->root();

        $bounds = $scene->bounds() ?? new Rectangle(0, 0, 0, 0);
        $width = $bounds->width + 2 * self::MARGIN;
        $height = $bounds->height + 2 * self::MARGIN;
        $writer->attributes($svg, [
            'viewBox' => \sprintf('%d %d %d %d', $bounds->x - self::MARGIN, $bounds->y - self::MARGIN, $width, $height),
            'width' => (string) $width,
            'height' => (string) $height,
            'font-family' => 'sans-serif',
            'font-size' => (string) self::FONT_SIZE,
        ]);

        $writer->child($svg, 'metadata', [])->textContent = $this->ascii($scene);

        foreach ($scene->canvas->nodes as $node) {
            $this->node($writer, $svg, $node);
        }

        $boxes = [];
        foreach ($scene->canvas->nodes as $node) {
            $boxes[$node->id] = $node->box;
        }

        // A canvas holds no edge whose ends it lacks.
        foreach ($scene->canvas->edges as $edge) {
            $this->edge($writer, $svg, $edge, $boxes[$edge->fromNode], $boxes[$edge->toNode]);
        }

        foreach ($scene->strokes as $stroke) {
            $this->stroke($writer, $svg, $stroke);
        }

        // The board already went through its limits: the image drawn of it is never refused for its size.
        return new SvgSanitizer()->withPolicy(new Policy(maxBytes: \PHP_INT_MAX, maxElements: \PHP_INT_MAX, idPrefix: null)->withElements('metadata'))
            ->sanitize($writer->xml())
            ->svg;
    }

    /**
     * The board an export carries.
     *
     * @throws InvalidWhiteboard when the image is not an export of a board
     */
    public function import(string $svg): Scene
    {
        $this->limits->checkFile($svg);

        // The image is read without network, document type or entities: an entity could inflate it, or read a file.
        if (1 === preg_match('/<!(?:DOCTYPE|ENTITY)/i', $svg)) {
            throw InvalidWhiteboard::because('An export of a board declares no document type.');
        }

        $previous = libxml_use_internal_errors(true);

        try {
            $document = XMLDocument::createFromString($svg, \LIBXML_NONET);
        } catch (DOMException) {
            throw InvalidWhiteboard::because('An export of a board is an SVG image.');
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        // Checked again on the tree: a document in UTF-16 or UTF-32 hides its declaration from the search above.
        if ($document->doctype instanceof DocumentType) {
            throw InvalidWhiteboard::because('An export of a board declares no document type.');
        }

        $metadata = $document->getElementsByTagNameNS(SvgWriter::NAMESPACE, 'metadata')->item(0);

        if (!$metadata instanceof Element) {
            throw InvalidWhiteboard::because('The image carries no board.');
        }

        return WhiteboardFile::decode($metadata->textContent ?? '', $this->limits);
    }

    private function node(SvgWriter $writer, Element $svg, Node $node): void
    {
        $box = $node->box;
        $color = $this->palette->resolve($node->color, $this->palette->line);
        $group = $writer->child($svg, 'g', []);

        if ($node instanceof GroupNode) {
            $writer->child($group, 'rect', [...$this->box($box), 'rx' => '8', 'fill' => $color, 'fill-opacity' => '0.08', 'stroke' => $color, 'stroke-width' => '2']);
            $this->lines($writer, $group, $box->x, $box->y - 8, (string) $node->label);

            return;
        }

        $writer->child($group, 'rect', [
            ...$this->box($box),
            'rx' => '8',
            'fill' => $this->palette->paper,
            'stroke' => $color,
            'stroke-width' => '2',
            ...($node instanceof UnknownNode ? ['stroke-dasharray' => '6 4'] : []),
        ]);

        $text = match (true) {
            $node instanceof TextNode => $node->text,
            $node instanceof LinkNode => $node->url,
            $node instanceof FileNode => $node->file.$node->subpath,
            default => '',
        };

        $this->lines($writer, $group, $box->x + 12, $box->y + 12 + self::FONT_SIZE, $text);
    }

    /**
     * The text of a card as plain lines: its Markdown is shown as written, never rendered into markup.
     */
    private function lines(SvgWriter $writer, Element $parent, int $x, int $y, string $text): void
    {
        if ('' === $text) {
            return;
        }

        $element = $writer->child($parent, 'text', ['x' => (string) $x, 'y' => (string) $y, 'fill' => $this->palette->text]);

        foreach (\array_slice(explode("\n", $text), 0, self::MAX_LINES) as $index => $line) {
            $writer->child($element, 'tspan', ['x' => (string) $x, 'dy' => 0 === $index ? '0' : '1.25em'])->textContent = $this->printable($line);
        }
    }

    private function edge(SvgWriter $writer, Element $svg, Edge $edge, Rectangle $from, Rectangle $to): void
    {
        $start = $this->anchor($from, $edge->fromSide ?? $this->facing($from, $to));
        $end = $this->anchor($to, $edge->toSide ?? $this->facing($to, $from));
        $color = $this->palette->resolve($edge->color, $this->palette->ink);
        $group = $writer->child($svg, 'g', ['stroke' => $color, 'fill' => $color]);

        $writer->child($group, 'line', ['x1' => $this->number($start[0]), 'y1' => $this->number($start[1]), 'x2' => $this->number($end[0]), 'y2' => $this->number($end[1]), 'stroke-width' => '2']);

        if (EdgeEnd::Arrow === $edge->startShape()) {
            $this->arrowhead($writer, $group, $end, $start, 12);
        }

        if (EdgeEnd::Arrow === $edge->endShape()) {
            $this->arrowhead($writer, $group, $start, $end, 12);
        }

        if (null !== $edge->label && '' !== $edge->label) {
            $label = $writer->child($group, 'text', [
                'x' => $this->number(($start[0] + $end[0]) / 2),
                'y' => $this->number(($start[1] + $end[1]) / 2 - 6),
                'text-anchor' => 'middle',
                'stroke' => 'none',
                'fill' => $this->palette->text,
            ]);
            $label->textContent = $this->printable($edge->label);
        }
    }

    private function stroke(SvgWriter $writer, Element $svg, Stroke $stroke): void
    {
        $ink = $this->palette->resolve($stroke->color, $this->palette->ink);
        $pen = ['fill' => 'none', 'stroke' => $ink, 'stroke-width' => (string) $stroke->width, 'stroke-linecap' => 'round', 'stroke-linejoin' => 'round'];
        [$first] = $stroke->points;
        $second = $stroke->points[1] ?? $first;

        match ($stroke->kind) {
            StrokeKind::Freehand => 1 === \count($stroke->points)
                ? $writer->child($svg, 'circle', ['cx' => (string) $first->x, 'cy' => (string) $first->y, 'r' => $this->number($stroke->width / 2), 'fill' => $ink])
                : $writer->child($svg, 'polyline', [...$pen, 'points' => implode(' ', array_map(static fn (Point $point): string => $point->x.','.$point->y, $stroke->points))]),
            StrokeKind::Line, StrokeKind::Arrow => $writer->child($svg, 'line', [...$pen, 'x1' => (string) $first->x, 'y1' => (string) $first->y, 'x2' => (string) $second->x, 'y2' => (string) $second->y]),
            StrokeKind::Rectangle => $writer->child($svg, 'rect', [...$pen, ...$this->box($stroke->box())]),
            StrokeKind::Ellipse => $writer->child($svg, 'ellipse', [
                ...$pen,
                'cx' => $this->number(($first->x + $second->x) / 2),
                'cy' => $this->number(($first->y + $second->y) / 2),
                'rx' => $this->number(abs($second->x - $first->x) / 2),
                'ry' => $this->number(abs($second->y - $first->y) / 2),
            ]),
        };

        if (StrokeKind::Arrow === $stroke->kind) {
            $head = $writer->child($svg, 'g', ['fill' => $ink]);
            $this->arrowhead($writer, $head, [$first->x, $first->y], [$second->x, $second->y], max(12, 3 * $stroke->width));
        }
    }

    /**
     * A filled triangle whose tip is the end of the line from `$from` to `$tip`.
     *
     * @param array{float|int, float|int} $from
     * @param array{float|int, float|int} $tip
     */
    private function arrowhead(SvgWriter $writer, Element $parent, array $from, array $tip, int $length): void
    {
        $dx = $tip[0] - $from[0];
        $dy = $tip[1] - $from[1];
        $distance = hypot($dx, $dy);

        if (0.0 === $distance) {
            return;
        }

        [$ux, $uy] = [$dx / $distance, $dy / $distance];
        $baseX = $tip[0] - $ux * $length;
        $baseY = $tip[1] - $uy * $length;
        $half = $length / 2;

        $writer->child($parent, 'polygon', ['stroke' => 'none', 'points' => implode(' ', [
            $this->number($tip[0]).','.$this->number($tip[1]),
            $this->number($baseX - $uy * $half).','.$this->number($baseY + $ux * $half),
            $this->number($baseX + $uy * $half).','.$this->number($baseY - $ux * $half),
        ])]);
    }

    /**
     * The side of a card that faces another, for an edge that names none.
     */
    private function facing(Rectangle $box, Rectangle $other): Side
    {
        $dx = ($other->x + $other->width / 2) - ($box->x + $box->width / 2);
        $dy = ($other->y + $other->height / 2) - ($box->y + $box->height / 2);

        if (abs($dx) >= abs($dy)) {
            return $dx >= 0 ? Side::Right : Side::Left;
        }

        return $dy < 0 ? Side::Top : Side::Bottom;
    }

    /**
     * The middle of a side of a card.
     *
     * @return array{float|int, float|int}
     */
    private function anchor(Rectangle $box, Side $side): array
    {
        return match ($side) {
            Side::Top => [$box->x + $box->width / 2, $box->y],
            Side::Right => [$box->right(), $box->y + $box->height / 2],
            Side::Bottom => [$box->x + $box->width / 2, $box->bottom()],
            Side::Left => [$box->x, $box->y + $box->height / 2],
        };
    }

    /**
     * @return array{x: string, y: string, width: string, height: string}
     */
    private function box(Rectangle $box): array
    {
        return ['x' => (string) $box->x, 'y' => (string) $box->y, 'width' => (string) $box->width, 'height' => (string) $box->height];
    }

    /**
     * A coordinate to a tenth of a unit, without trailing zeros.
     */
    private function number(float|int $value): string
    {
        return rtrim(rtrim(\sprintf('%.1F', $value), '0'), '.');
    }

    /**
     * The board's JSON with every character beyond ASCII escaped, since XML 1.0 refuses some that JSON lets through
     * unescaped, such as U+FFFE.
     *
     * @throws InvalidWhiteboard when a text is not UTF-8
     */
    private function ascii(Scene $scene): string
    {
        try {
            return json_encode($scene->toCanvas()->toArray(), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_PRESERVE_ZERO_FRACTION);
        } catch (JsonException $jsonException) {
            throw InvalidWhiteboard::because('The board cannot be written as JSON: '.$jsonException->getMessage());
        }
    }

    /**
     * XML 1.0 holds no control character but tab, line feed and carriage return, nor U+FFFE and U+FFFF; none of their
     * bytes occurs inside another character of UTF-8, so they are replaced byte for byte.
     */
    private function printable(string $text): string
    {
        return strtr($text, self::UNPRINTABLE);
    }
}
