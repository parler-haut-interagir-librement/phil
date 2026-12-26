<?php

declare(strict_types=1);

namespace Phil\ThemeBuilder\Tests\Unit\Web;

use Phil\ThemeBuilder\BackgroundChoice;
use Phil\ThemeBuilder\ContrastTarget;
use Phil\ThemeBuilder\Exception\ColorProblem;
use Phil\ThemeBuilder\PaletteTheme;
use Phil\ThemeBuilder\ReadablePairs;
use Phil\ThemeBuilder\Tests\Unit\PhilUx;
use Phil\ThemeBuilder\Web\ThemeChoice;
use Phil\ThemeBuilder\Web\ThemePreview;
use Phil\UxCss\Token\Tone;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ThemePreview::class)]
final class ThemePreviewTest extends TestCase
{
    public function testShowsWhatTheColoursGive(): void
    {
        $builder = PhilUx::builder();
        $preview = ThemePreview::of(new ThemeChoice('#1a5fb4', '#f5c211', ContrastTarget::AAA), $builder);

        self::assertInstanceOf(PaletteTheme::class, $preview->palette);
        self::assertSame(ContrastTarget::AAA, $preview->palette->target);
        self::assertSame([], $preview->problems);
        self::assertCount(26, $preview->tones);
        self::assertTrue(array_is_list($preview->tones));
        self::assertSame(['accent', 'brand'], $this->sorted(array_unique(array_map(static fn (Tone $tone): string => $tone->hue, $preview->tones))));
        self::assertContains('accent-loud', array_map(static fn (BackgroundChoice $choice): string => $choice->name, $preview->backgrounds));
        self::assertEquals(ReadablePairs::among($preview->palette->theme->sheet, ['brand', 'accent'], 7.0), $preview->pairs);
        self::assertSame(
            ['brand' => $builder->suggest('#1a5fb4', target: ContrastTarget::AAA), 'accent' => $builder->suggest('#f5c211', target: ContrastTarget::AAA)],
            $preview->suggestions,
        );
    }

    public function testAColourShownAsItIsHasNoSuggestion(): void
    {
        $preview = ThemePreview::of(new ThemeChoice('#1a5fb4'), PhilUx::builder());

        self::assertSame([], $preview->suggestions);
        self::assertCount(13, $preview->tones);
    }

    public function testNamesEveryColourItCannotRead(): void
    {
        $preview = ThemePreview::of(new ThemeChoice('oklch(0.5 0.1 250 / 0.5)', 'oklch(0.5 0.4 250)'), PhilUx::builder());

        self::assertNull($preview->palette);
        self::assertSame(['brand' => ColorProblem::Translucent, 'accent' => ColorProblem::OutsideSrgb], $preview->problems);
        self::assertSame([], $preview->tones);
        self::assertSame('', $preview->css());
        self::assertSame(['accent' => ColorProblem::Unreadable], ThemePreview::of(new ThemeChoice('#fff', 'x'), PhilUx::builder())->problems);
    }

    public function testPaintsThePreviewAlone(): void
    {
        $preview = ThemePreview::of(new ThemeChoice('#1a5fb4'), PhilUx::builder());
        $css = $preview->css();

        self::assertStringStartsWith(".phil-theme-preview {\n    --phil-brand-05: ", $css);
        self::assertStringContainsString("}\n.phil-theme-preview [data-phil-tone=\"--phil-brand-05\"] { background-color: var(--phil-brand-05); }\n.phil-theme-preview [data-phil-tone=\"--phil-brand-10\"] {", $css);
        self::assertStringContainsString(" }\n.phil-theme-preview [data-phil-background=\"surface\"] { background-color: var(--phil-color-surface); color: var(--phil-color-text); }\n", $css);
        self::assertSame(1 + 13 + \count($preview->backgrounds), substr_count($css, '{'));
        self::assertStringEndsWith(" }\n", $css);
        self::assertStringNotContainsString(':root', $css);
    }

    /**
     * @param array<array-key, string> $names
     *
     * @return list<string>
     */
    private function sorted(array $names): array
    {
        sort($names);

        return $names;
    }
}
