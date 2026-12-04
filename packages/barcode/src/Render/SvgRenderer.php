<?php

declare(strict_types=1);

namespace Phil\Barcode\Render;

use Phil\Barcode\Barcode;

/**
 * A code as a standalone SVG image, sized in millimetres for print: a light background with the quiet zones, each
 * dark run of modules a rectangle drawn with crisp edges, the guard bars of the EAN/UPC family reaching down into the
 * legend, and the legend in a monospace font. The image carries `role="img"` and a `<title>` that screen readers
 * announce; every text it writes is escaped for XML.
 */
final readonly class SvgRenderer
{
    public function __construct(
        private RenderOptions $options = new RenderOptions(),
    ) {
    }

    /**
     * The SVG of the code; `$title` names it for screen readers, the code's description when empty.
     */
    public function render(Barcode $barcode, string $title = ''): string
    {
        $o = $this->options;
        $x = $o->moduleWidth;
        [$left] = $o->quietZones($barcode);
        $top = $o->topBand($barcode);
        $bars = $o->barHeight($barcode);
        // Only an EAN/UPC has guard bars, which reach halfway into the legend.
        $guard = $o->textBand() / 2;
        $path = '';

        preg_match_all('/1+/', $barcode->modules, $runs, \PREG_OFFSET_CAPTURE);

        foreach ($runs[0] as [$run, $at]) {
            $height = $bars + ('1' === $barcode->guards[$at] ? $guard : 0.0);
            $path .= 'M'.$this->number(($left + $at) * $x).' '.$this->number($top).'h'.$this->number(\strlen($run) * $x).'v'.$this->number($height).'h-'.$this->number(\strlen($run) * $x).'z';
        }

        $texts = '';

        foreach ($o->legend($barcode) as $span) {
            $y = $span->above ? $o->fontSize() : $top + $bars + $o->fontSize();
            $texts .= '<text x="'.$this->number(($left + $span->center) * $x).'" y="'.$this->number($y).'">'.$this->escape($span->text).'</text>';
        }

        $width = $this->number($o->width($barcode));
        $height = $this->number($o->height($barcode));
        $name = '' === $title ? $barcode->description() : $title;

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.$width.' '.$height.'" width="'.$width.'mm" height="'.$height.'mm" role="img" shape-rendering="crispEdges">'
            .'<title>'.$this->escape($name).'</title>'
            .'<rect width="'.$width.'" height="'.$height.'" fill="'.$o->light.'"/>'
            .'<path fill="'.$o->dark.'" d="'.$path.'"/>'
            .('' === $texts ? '' : '<g fill="'.$o->dark.'" font-family="ui-monospace, monospace" font-size="'.$this->number($o->fontSize()).'" text-anchor="middle">'.$texts.'</g>')
            .'</svg>';
    }

    /**
     * A length to the thousandth of a millimetre, its trailing zeros dropped.
     */
    private function number(float $value): string
    {
        $text = rtrim(rtrim(\sprintf('%.3F', $value), '0'), '.');

        return '-0' === $text ? '0' : $text;
    }

    /**
     * The text escaped for XML, its control characters — which XML 1.0 cannot hold — made spaces.
     */
    private function escape(string $text): string
    {
        return htmlspecialchars((string) preg_replace('/[\x00-\x1F\x7F]/', ' ', $text), \ENT_QUOTES | \ENT_SUBSTITUTE | \ENT_XML1, 'UTF-8');
    }
}
