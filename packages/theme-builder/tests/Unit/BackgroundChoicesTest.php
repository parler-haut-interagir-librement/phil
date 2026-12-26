<?php

declare(strict_types=1);

namespace Phil\ThemeBuilder\Tests\Unit;

use Phil\ThemeBuilder\BackgroundChoice;
use Phil\ThemeBuilder\BackgroundChoices;
use Phil\UxCss\Token\TokenSheet;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(BackgroundChoices::class)]
#[CoversClass(BackgroundChoice::class)]
final class BackgroundChoicesTest extends TestCase
{
    private const string SHEET = '
        --phil-color-text: light-dark(oklch(0 0 0), oklch(1 0 0));
        --phil-color-surface: light-dark(oklch(1 0 0), oklch(0 0 0));
        --phil-color-surface-raised: light-dark(oklch(1 0 0), oklch(0.5 0 0));
        --phil-color-brand-fill-quiet: oklch(1 0 0);
        --phil-color-brand-on-quiet: oklch(0 0 0);
        --phil-color-brand-fill-loud: light-dark(oklch(0.5 0 0), oklch(0 0 0));
        --phil-color-brand-on-loud: oklch(0 0 0);
        --phil-color-odd-fill-quiet: canvas;
        --phil-color-odd-on-quiet: oklch(0 0 0);
    ';

    public function testNamesTheBackgroundsWithTheLowerRatioOfTheTwoSchemes(): void
    {
        $choices = BackgroundChoices::of(TokenSheet::fromCss(self::SHEET));

        self::assertSame(
            [
                ['surface', '--phil-color-surface', '--phil-color-text', '21.0', true],
                ['surface-raised', '--phil-color-surface-raised', '--phil-color-text', '6.0', true],
                ['brand-quiet', '--phil-color-brand-fill-quiet', '--phil-color-brand-on-quiet', '21.0', true],
                ['brand-loud', '--phil-color-brand-fill-loud', '--phil-color-brand-on-loud', '1.0', false],
            ],
            array_map($this->row(...), $choices),
        );
        self::assertSame('background-color: var(--phil-color-brand-fill-loud); color: var(--phil-color-brand-on-loud);', $choices[3]->css());
    }

    public function testMeasuresOneTextOnThemAll(): void
    {
        $choices = BackgroundChoices::of(TokenSheet::fromCss(self::SHEET), '--phil-color-brand-on-quiet');

        self::assertSame(['1.0', '3.5', '21.0', '1.0'], array_map(static fn (BackgroundChoice $choice): string => \sprintf('%.1f', $choice->ratio), $choices));
        self::assertSame(['--phil-color-brand-on-quiet'], array_values(array_unique(array_map(static fn (BackgroundChoice $choice): string => $choice->text, $choices))));
        self::assertSame([], BackgroundChoices::of(TokenSheet::fromCss(self::SHEET), '--phil-color-nope'));
    }

    public function testReadsFromTheContrastOfTheRule(): void
    {
        self::assertTrue(new BackgroundChoice('a', '--a', '--b', 4.5)->isReadable());
        self::assertFalse(new BackgroundChoice('a', '--a', '--b', 4.49)->isReadable());
    }

    /**
     * @return array{string, string, string, string, bool}
     */
    private function row(BackgroundChoice $choice): array
    {
        return [$choice->name, $choice->background, $choice->text, \sprintf('%.1f', $choice->ratio), $choice->isReadable()];
    }
}
