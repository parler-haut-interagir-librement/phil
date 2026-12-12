<?php

declare(strict_types=1);

namespace Phil\Heatmaps\Tests\Unit\Rendering;

use Phil\Heatmaps\Grid\GridCell;
use Phil\Heatmaps\Reading\ClickHeatmap;
use Phil\Heatmaps\Reading\ShownCell;
use Phil\Heatmaps\Rendering\SvgHeatmapRenderer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SvgHeatmapRenderer::class)]
final class SvgHeatmapRendererTest extends TestCase
{
    public function testEachShownCellIsASquareScaledAgainstTheBusiest(): void
    {
        $map = new ClickHeatmap(12, [
            new ShownCell(GridCell::of(1, 0, 0), 9),
            new ShownCell(GridCell::of(2, 3, 2), 3),
            new ShownCell(GridCell::of(8, 255, 1), 4),
        ]);

        self::assertSame(
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1000 1000" preserveAspectRatio="none" role="img" fill="currentColor">'
            .'<title>Clicks on the home page</title>'
            .'<rect x="0" y="0" width="500" height="500" fill-opacity="1" data-page-views="9"><title>9</title></rect>'
            .'<rect x="750" y="500" width="250" height="250" fill-opacity="0.33" data-page-views="3"><title>3</title></rect>'
            .'<rect x="996.094" y="3.906" width="3.906" height="3.906" fill-opacity="0.44" data-page-views="4"><title>4</title></rect>'
            .'</svg>',
            new SvgHeatmapRenderer()->render($map, 'Clicks on the home page'),
        );
    }

    public function testTheTitleIsEscaped(): void
    {
        self::assertSame(
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1000 1000" preserveAspectRatio="none" role="img" fill="currentColor"><title>&lt;b&gt; &amp; &quot;x&quot; &apos;y&apos; '."\u{FFFD}".'</title></svg>',
            new SvgHeatmapRenderer()->render(new ClickHeatmap(null, []), "<b> & \"x\" 'y' \xFF"),
        );
    }
}
