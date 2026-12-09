<?php

declare(strict_types=1);

namespace Phil\PdfWatermark;

use InvalidArgumentException;
use Phil\PdfWatermark\Exception\UnreadablePdf;
use Phil\PdfWatermark\Pdf\Dictionary;
use Phil\PdfWatermark\Pdf\Document;
use Phil\PdfWatermark\Pdf\Name;
use Phil\PdfWatermark\Pdf\Page;
use Phil\PdfWatermark\Pdf\Reference;
use Phil\PdfWatermark\Pdf\Stream;
use Phil\PdfWatermark\Pdf\Writer;

/**
 * Stamps a mark on every page of a PDF, in plain PHP, by an incremental update: the original bytes stay as they are, and
 * the update adds the line of text over each page and the same text in the document's information (`/Watermark`). The
 * line is a pagination artifact in the tagged structure, which screen readers do not read; it is drawn in grey, in
 * the standard Helvetica, along the edge chosen. The same PDF and the same mark always give the same bytes.
 */
final readonly class Watermarker
{
    public const int MIN_SIZE = 5;

    public const int MAX_SIZE = 12;

    private const string FONT = 'PhilWatermark';

    /**
     * @param int   $size   the size of the text, in points, 5 to 12
     * @param float $margin the distance from the edges of the page, in points, 0 to 144
     * @param float $grey   the grey of the text, from 0 (black) to 1 (white)
     */
    public function __construct(
        private int $size = 7,
        private float $margin = 18.0,
        private float $grey = 0.45,
    ) {
        if ($size < self::MIN_SIZE || $size > self::MAX_SIZE || $margin < 0 || $margin > 144 || $grey < 0 || $grey > 1) {
            throw new InvalidArgumentException(\sprintf('A watermark has a size of %d to %d points, a margin of 0 to 144 points and a grey from 0 to 1.', self::MIN_SIZE, self::MAX_SIZE));
        }
    }

    /**
     * @throws UnreadablePdf when the bytes are not a PDF, are damaged or encrypted, or have no page
     */
    public function stamp(string $pdf, Mark $mark, Edge $edge = Edge::Bottom): string
    {
        $document = Document::read($pdf);
        $trailer = $document->trailer();

        if ($document->isEncrypted()) {
            throw UnreadablePdf::because('it is encrypted.');
        }

        $root = $trailer->get('Root');
        $pages = $document->pages();

        if (!$root instanceof Reference || [] === $pages) {
            throw UnreadablePdf::because('it has no page.');
        }

        $next = $document->size();
        $font = new Reference($next++, 0);
        $open = new Reference($next++, 0);
        $objects = [
            $font->number => [0, new Dictionary(['Type' => new Name('Font'), 'Subtype' => new Name('Type1'), 'BaseFont' => new Name('Helvetica'), 'Encoding' => new Name('WinAnsiEncoding')])],
            $open->number => [0, new Stream(new Dictionary(), "q\n")],
        ];
        $stamps = [];
        $text = Writer::value($mark->latin());

        foreach ($pages as $page) {
            [$resources, $name] = $this->resources($document, $page, $font);
            $content = $this->content($name, $text, $this->matrix($document, $page, $edge));
            $stamp = $stamps[$content] ??= new Reference($next++, 0);
            $objects[$stamp->number] = [0, new Stream(new Dictionary(), $content)];
            $objects[$page->reference->number] = [$page->reference->generation, $page->dictionary
                ->with('Resources', $resources)
                ->with('Contents', [$open, ...$this->contents($document, $page), $stamp]),
            ];
        }

        $info = $trailer->get('Info');
        $kept = $document->resolve($info);
        $info = $info instanceof Reference ? $info : new Reference($next, 0);
        $objects[$info->number] = [$info->generation, ($kept instanceof Dictionary ? $kept : new Dictionary())->with('Watermark', $mark->utf16())];
        $update = new Dictionary(['Root' => $root, 'Info' => $info]);

        if (\is_array($id = $trailer->get('ID'))) {
            $update = $update->with('ID', $id);
        }

        return Writer::update($pdf, $document, $objects, $update);
    }

    /**
     * Checks that the PDF can be stamped, as it is uploaded, so that it is not found unreadable when a buyer downloads
     * it: the stamp of a product that asks for one is refused rather than left out.
     *
     * @throws UnreadablePdf when `stamp()` would refuse the bytes
     */
    public function check(string $pdf): void
    {
        $this->stamp($pdf, Mark::of('check'));
    }

    /**
     * The page's resources, its own or inherited, with the font of the mark under a name no other font of the page uses.
     *
     * @return array{Dictionary, string}
     */
    private function resources(Document $document, Page $page, Reference $font): array
    {
        $resources = $document->resolve($page->attribute('Resources'));
        $resources = $resources instanceof Dictionary ? $resources : new Dictionary();

        $fonts = $document->resolve($resources->get('Font'));
        $fonts = $fonts instanceof Dictionary ? $fonts : new Dictionary();

        $name = self::FONT;

        for ($i = 2; $fonts->has($name); ++$i) {
            $name = self::FONT.$i;
        }

        return [$resources->with('Font', $fonts->with($name, $font)), $name];
    }

    /**
     * The page's content streams, in order.
     *
     * @return array<mixed>
     */
    private function contents(Document $document, Page $page): array
    {
        $contents = $page->dictionary->get('Contents');

        if ($contents instanceof Reference && \is_array($array = $document->resolve($contents))) {
            $contents = $array;
        }

        return match (true) {
            null === $contents => [],
            \is_array($contents) => $contents,
            default => [$contents],
        };
    }

    private function content(string $font, string $text, string $matrix): string
    {
        return "\nQ\nq\n/Artifact <</Type /Pagination /Subtype /Watermark>> BDC\nBT\n/".$font.' '.$this->size." Tf\n0 Tr\n"
            .Writer::value($this->grey)." g\n".$matrix." Tm\n".$text." Tj\nET\nEMC\nQ\n";
    }

    /**
     * The text matrix that sets the line along the edge as the reader sees it, the page turned by its `/Rotate`: from
     * the corner at the left of that edge, in by the margin, the baseline running along the edge.
     */
    private function matrix(Document $document, Page $page, Edge $edge): string
    {
        [$left, $bottom, $right, $top] = $this->box($document, $page);
        $rotate = $document->resolve($page->attribute('Rotate'));
        // A turn that is no multiple of 90 degrees, or no integer, is ignored, as readers ignore it.
        $rotate = \is_int($rotate) ? (($rotate % 360) + 360) % 360 : $rotate;

        // The corner at the reader's bottom left, the direction of the baseline, and the reader's up.
        [$corner, $along, $up, $height] = match ($rotate) {
            90 => [[$right, $bottom], [0, 1], [-1, 0], $right - $left],
            180 => [[$right, $top], [-1, 0], [0, -1], $top - $bottom],
            270 => [[$left, $top], [0, -1], [1, 0], $right - $left],
            default => [[$left, $bottom], [1, 0], [0, 1], $top - $bottom],
        };
        $rise = Edge::Bottom === $edge ? $this->margin : $height - $this->margin - $this->size;
        $x = $corner[0] + $along[0] * $this->margin + $up[0] * $rise;
        $y = $corner[1] + $along[1] * $this->margin + $up[1] * $rise;

        return implode(' ', array_map(Writer::value(...), [$along[0], $along[1], $up[0], $up[1], $x, $y]));
    }

    /**
     * The visible box of the page, its crop box or else its media box, as left, bottom, right and top; a US Letter
     * page when it has neither.
     *
     * @return array{int|float, int|float, int|float, int|float}
     */
    private function box(Document $document, Page $page): array
    {
        foreach (['CropBox', 'MediaBox'] as $key) {
            $box = $document->resolve($page->attribute($key));

            if (\is_array($box) && 4 === \count($box) && array_all($box, static fn (mixed $side): bool => \is_int($side) || \is_float($side))) {
                /** @var list<int|float> $box */
                [$x1, $y1, $x2, $y2] = $box;

                return [min($x1, $x2), min($y1, $y2), max($x1, $x2), max($y1, $y2)];
            }
        }

        return [0.0, 0.0, 612.0, 792.0];
    }
}
