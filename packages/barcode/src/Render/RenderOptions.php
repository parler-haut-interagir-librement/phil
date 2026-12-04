<?php

declare(strict_types=1);

namespace Phil\Barcode\Render;

use Phil\Barcode\Barcode;
use Phil\Barcode\Exception\InvalidOption;
use Phil\Barcode\TextSpan;

/**
 * How large a code is drawn, in millimetres, and in what colours: the width of a module, the height of the bars, the
 * quiet zones and the legend. Left out, the bar height is the least the symbology's standard asks at that module
 * width, 12.7 mm at least for Code 128 and GS1-128, and the quiet zones are the standard's.
 */
final readonly class RenderOptions
{
    private const string COLOUR = '/^#[0-9a-fA-F]{6}$/D';

    /**
     * @param float      $moduleWidth the width of the narrowest bar, from 0.1 to 2 mm; 0.33 mm is the EAN nominal
     * @param float|null $barHeight   the height of the bars, from 2 to 200 mm; null for the symbology's
     * @param int|null   $quietZone   the light modules on each side, 0 to 50; null for the standard's on each side
     * @param bool       $text        whether the legend is drawn
     * @param float|null $fontSize    the height of the legend's characters, from 1 to 20 mm; null for eight modules,
     *                                1.5 mm at least
     * @param string     $dark        the colour of the bars, `#rrggbb`
     * @param string     $light       the colour of the background, `#rrggbb`
     *
     * @throws InvalidOption when an option is out of its range
     */
    public function __construct(
        public float $moduleWidth = 0.33,
        public ?float $barHeight = null,
        public ?int $quietZone = null,
        public bool $text = true,
        public ?float $fontSize = null,
        public string $dark = '#000000',
        public string $light = '#ffffff',
    ) {
        if ($moduleWidth < 0.1 || $moduleWidth > 2.0) {
            throw InvalidOption::of('module width', 'from 0.1 to 2 mm', (string) $moduleWidth);
        }

        if (null !== $barHeight && ($barHeight < 2.0 || $barHeight > 200.0)) {
            throw InvalidOption::of('bar height', 'from 2 to 200 mm', (string) $barHeight);
        }

        if (null !== $quietZone && ($quietZone < 0 || $quietZone > 50)) {
            throw InvalidOption::of('quiet zone', 'from 0 to 50 modules', (string) $quietZone);
        }

        if (null !== $fontSize && ($fontSize < 1.0 || $fontSize > 20.0)) {
            throw InvalidOption::of('font size', 'from 1 to 20 mm', (string) $fontSize);
        }

        foreach (['dark colour' => $dark, 'light colour' => $light] as $name => $colour) {
            if (1 !== preg_match(self::COLOUR, $colour)) {
                throw InvalidOption::of($name, 'a colour written #rrggbb', '"'.$colour.'"');
            }
        }
    }

    /**
     * The light modules on the left and on the right of a code.
     *
     * @return array{int, int}
     */
    public function quietZones(Barcode $barcode): array
    {
        return null === $this->quietZone ? $barcode->symbology->quietZone() : [$this->quietZone, $this->quietZone];
    }

    /**
     * The height of the bars, in millimetres.
     */
    public function barHeight(Barcode $barcode): float
    {
        if (null !== $this->barHeight) {
            return $this->barHeight;
        }

        $minimum = $barcode->symbology->minimumBarHeight($this->moduleWidth, $barcode->width());

        return $barcode->symbology->isEanUpc() ? $minimum : max(12.7, $minimum);
    }

    /**
     * The height of the legend's characters, in millimetres.
     */
    public function fontSize(): float
    {
        return $this->fontSize ?? max(1.5, 8 * $this->moduleWidth);
    }

    /**
     * The height of the band under the bars that holds the legend; nothing when it is not drawn.
     */
    public function textBand(): float
    {
        return $this->text ? 1.25 * $this->fontSize() : 0.0;
    }

    /**
     * The height of the band over the bars, for the `ISBN` line; nothing when there is none or it is not drawn.
     */
    public function topBand(Barcode $barcode): float
    {
        foreach ($barcode->legend as $span) {
            if ($span->above) {
                return $this->textBand();
            }
        }

        return 0.0;
    }

    /**
     * The width of the drawn code, quiet zones included, in millimetres.
     */
    public function width(Barcode $barcode): float
    {
        [$left, $right] = $this->quietZones($barcode);

        return ($left + $barcode->width() + $right) * $this->moduleWidth;
    }

    /**
     * The height of the drawn code, legend included, in millimetres.
     */
    public function height(Barcode $barcode): float
    {
        return $this->topBand($barcode) + $this->barHeight($barcode) + $this->textBand();
    }

    /**
     * The pieces of the legend drawn: all of them, or none.
     *
     * @return list<TextSpan>
     */
    public function legend(Barcode $barcode): array
    {
        return $this->text ? $barcode->legend : [];
    }
}
