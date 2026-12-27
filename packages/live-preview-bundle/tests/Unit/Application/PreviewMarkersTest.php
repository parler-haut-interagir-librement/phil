<?php

declare(strict_types=1);

namespace Phil\LivePreviewBundle\Tests\Unit\Application;

use Phil\LivePreviewBundle\Application\PreviewMarkers;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(PreviewMarkers::class)]
final class PreviewMarkersTest extends TestCase
{
    public function testThePublishedPageCarriesNoAttribute(): void
    {
        $markers = new PreviewMarkers();

        self::assertFalse($markers->isActive());
        self::assertSame('', $markers->field('article[title]').$markers->block('7', 'article[body]'));
    }

    public function testAPreviewNamesItsFieldsAndBlocks(): void
    {
        $markers = new PreviewMarkers();

        self::assertSame([
            ' data-preview-field="article[title]"',
            ' data-preview-block="7"',
            ' data-preview-block="7" data-preview-field="article[body]"',
            ' data-preview-field="article[body]"',
            '',
        ], $markers->during(static fn (): array => [
            $markers->field('article[title]'),
            $markers->block('7'),
            $markers->block('7', 'article[body]'),
            $markers->block(null, 'article[body]'),
            $markers->block(null),
        ]));
    }

    public function testANameNeverLeavesItsAttribute(): void
    {
        $markers = new PreviewMarkers();

        self::assertSame(
            " data-preview-field=\"&quot; onclick=&#039;a&#039; &lt;b&gt; \u{FFFD}\"",
            $markers->during(static fn (): string => $markers->field("\" onclick='a' <b> \xFF")),
        );
    }

    public function testTheMarkersStopWithTheOuterPreviewEvenWhenItFails(): void
    {
        $markers = new PreviewMarkers();
        $markers->during(static function () use ($markers): void {
            $markers->during(static fn (): null => null);
            self::assertTrue($markers->isActive());
        });
        self::assertFalse($markers->isActive());

        try {
            $markers->during(static fn (): never => throw new RuntimeException('The template fails.'));
        } catch (RuntimeException) {
        }

        self::assertFalse($markers->isActive());
    }
}
