<?php

declare(strict_types=1);

namespace Phil\Heatmaps\Rendering;

use Phil\Heatmaps\Reading\ClickHeatmap;

/**
 * Draws a click map as an SVG to lay over a capture of the page: one square per shown cell, more opaque the more page
 * views reached it, in `currentColor` so that the theme chooses the colour.
 *
 * The SVG stretches to the box it is given (`preserveAspectRatio="none"`), since the cells are fractions of the
 * page. Each square carries its count in `data-page-views` and in a `<title>`, read by assistive technologies.
 */
final readonly class SvgHeatmapRenderer
{
    private const int VIEW_BOX = 1000;

    public function render(ClickHeatmap $map, string $title): string
    {
        $busiest = $map->busiest();
        $squares = '';

        foreach ($map->cells as $shown) {
            $squares .= \sprintf(
                '<rect x="%s" y="%s" width="%3$s" height="%3$s" fill-opacity="%4$s" data-page-views="%5$d"><title>%5$d</title></rect>',
                $this->number($shown->cell->left() * self::VIEW_BOX),
                $this->number($shown->cell->top() * self::VIEW_BOX),
                $this->number($shown->cell->size() * self::VIEW_BOX),
                $this->number(round($shown->pageViews / $busiest, 2)),
                $shown->pageViews,
            );
        }

        return \sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %1$d %1$d" preserveAspectRatio="none" role="img" fill="currentColor"><title>%2$s</title>%3$s</svg>',
            self::VIEW_BOX,
            htmlspecialchars($title, \ENT_QUOTES | \ENT_SUBSTITUTE | \ENT_XML1, 'UTF-8'),
            $squares,
        );
    }

    /**
     * Up to three decimals, without trailing zeros: the finest cell of a 1000 box is 3.90625 wide.
     */
    private function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 3, '.', ''), '0'), '.');
    }
}
