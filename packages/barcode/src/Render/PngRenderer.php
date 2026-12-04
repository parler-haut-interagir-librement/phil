<?php

declare(strict_types=1);

namespace Phil\Barcode\Render;

use Phil\Barcode\Barcode;
use Phil\Barcode\Exception\InvalidOption;

/**
 * A code as a PNG image, drawn with PHP's GD extension, which the package only suggests: the bars and the quiet
 * zones at a resolution in dots per inch, each module a whole number of pixels so that no bar blurs. The legend is
 * left to the SVG, GD's own fonts being too coarse for print.
 */
final readonly class PngRenderer
{
    /** The widest image drawn, in pixels; the bars are at most 18 898 pixels high, 200 mm at 2400 dpi. */
    public const int MAX_WIDTH = 20_000;

    /**
     * @param int $dpi the resolution of the printer, from 72 to 2400 dots per inch
     *
     * @throws InvalidOption when the resolution is out of its range
     */
    public function __construct(
        private RenderOptions $options = new RenderOptions(),
        private int $dpi = 300,
    ) {
        if ($dpi < 72 || $dpi > 2400) {
            throw InvalidOption::of('resolution', 'from 72 to 2400 dots per inch', (string) $dpi);
        }
    }

    /**
     * Whether GD is loaded, and a PNG can be drawn.
     */
    public static function isAvailable(): bool
    {
        return \function_exists('imagecreate');
    }

    /**
     * The width of a module in pixels at this resolution, one at least.
     */
    public function modulePixels(): int
    {
        return max(1, (int) round($this->options->moduleWidth * $this->dpi / 25.4));
    }

    /**
     * The bytes of the PNG file.
     *
     * @throws InvalidOption when GD is missing, or the image would be wider than 20 000 pixels
     */
    public function render(Barcode $barcode): string
    {
        if (!self::isAvailable()) {
            throw InvalidOption::of('PNG renderer', 'used with the GD extension loaded', 'no GD');
        }

        $module = $this->modulePixels();
        [$left, $right] = $this->options->quietZones($barcode);
        $width = ($left + $barcode->width() + $right) * $module;
        $height = max(1, (int) round($this->options->barHeight($barcode) * $this->dpi / 25.4));

        if ($width < 1 || $width > self::MAX_WIDTH) {
            throw InvalidOption::of('width of a PNG', 'at most '.self::MAX_WIDTH.' pixels wide', (string) $width);
        }

        $image = imagecreate($width, $height);

        if (false === $image) {
            throw InvalidOption::of('PNG image', 'created by GD', 'a failure');
        }

        // The first colour of a palette image is its background.
        imagecolorallocate($image, ...$this->rgb($this->options->light));
        $dark = imagecolorallocate($image, ...$this->rgb($this->options->dark));
        preg_match_all('/1+/', $barcode->modules, $runs, \PREG_OFFSET_CAPTURE);

        foreach ($runs[0] as [$run, $at]) {
            $x = ($left + $at) * $module;
            imagefilledrectangle($image, $x, 0, $x + \strlen($run) * $module - 1, $height - 1, (int) $dark);
        }

        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    /**
     * The red, green and blue of a colour the options checked as `#rrggbb`.
     *
     * @return array{int<0, 255>, int<0, 255>, int<0, 255>}
     */
    private function rgb(string $colour): array
    {
        $bytes = pack('H*', substr($colour, 1));

        return [\ord($bytes[0]), \ord($bytes[1]), \ord($bytes[2])];
    }
}
