<?php

declare(strict_types=1);

namespace Phil\Barcode\Render;

use Phil\Barcode\Barcode;
use Phil\Barcode\Exception\InvalidOption;

/**
 * Whether a code, drawn with the options given, will scan once printed on a label of a given size: it measures the
 * rectangle the code takes, quiet zones and legend included, before anything is printed, and lists what is wrong —
 * a quiet zone or bars below the standard, a module too narrow, a code larger than the label.
 */
final readonly class LabelFit
{
    /**
     * @param list<FitProblem> $problems
     * @param float            $width    the width the code takes, in millimetres, to the thousandth
     * @param float            $height   the height the code takes, in millimetres, to the thousandth
     */
    private function __construct(
        public array $problems,
        public float $width,
        public float $height,
    ) {
    }

    /**
     * @param float $labelWidth  the width of the label, in millimetres, its own margins left out
     * @param float $labelHeight the height of the label, in millimetres, its own margins left out
     *
     * @throws InvalidOption when a dimension of the label is not positive
     */
    public static function check(Barcode $barcode, RenderOptions $options, float $labelWidth, float $labelHeight): self
    {
        if ($labelWidth <= 0.0 || $labelHeight <= 0.0) {
            throw InvalidOption::of('size of a label', 'positive', $labelWidth.' × '.$labelHeight.' mm');
        }

        $symbology = $barcode->symbology;
        [$left, $right] = $options->quietZones($barcode);
        [$standardLeft, $standardRight] = $symbology->quietZone();
        // Every length is taken to the thousandth of a millimetre, finer than any printer places a dot: the noise of
        // floating-point arithmetic is neither a shortfall nor an overflow.
        $width = round($options->width($barcode), 3);
        $height = round($options->height($barcode), 3);
        $problems = [];

        if ($left < $standardLeft || $right < $standardRight) {
            $problems[] = FitProblem::QuietZoneTooNarrow;
        }

        if (round($options->barHeight($barcode), 3) < round($symbology->minimumBarHeight($options->moduleWidth, $barcode->width()), 3)) {
            $problems[] = FitProblem::BarsTooShort;
        }

        if ($options->moduleWidth < $symbology->minimumModuleWidth()) {
            $problems[] = FitProblem::ModuleTooNarrow;
        }

        if ($width > $labelWidth) {
            $problems[] = FitProblem::TooWide;
        }

        if ($height > $labelHeight) {
            $problems[] = FitProblem::TooTall;
        }

        return new self($problems, $width, $height);
    }

    /**
     * Whether nothing stands in the way of printing.
     */
    public function fits(): bool
    {
        return [] === $this->problems;
    }
}
