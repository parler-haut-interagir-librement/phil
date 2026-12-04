<?php

declare(strict_types=1);

namespace Phil\BarcodeBundle\Application;

use Phil\Barcode\Barcode;
use Phil\Barcode\Exception\InvalidBarcode;
use Phil\Barcode\Exception\InvalidOption;
use Phil\Barcode\Render\RenderOptions;
use Phil\Barcode\Render\SvgRenderer;
use Phil\Barcode\Scanner\Scan;
use Phil\Barcode\Scanner\ScannerInput;
use Phil\Barcode\Symbology;

/**
 * The codes of the application: drawn as SVG with the configured sizes and colours, each overridable for one code,
 * and scans read with the configured scanner settings. It holds only its configuration, the same for every request.
 */
final readonly class Barcodes
{
    /** The options one code may override, by their names in Twig. */
    private const array OPTIONS = ['module_width', 'bar_height', 'quiet_zone', 'text', 'font_size', 'dark', 'light', 'title'];

    /**
     * @param array{module_width: float, bar_height: float|null, quiet_zone: int|null, text: bool, font_size: float|null, dark: string, light: string} $defaults
     */
    public function __construct(
        private array $defaults,
        private ScannerInput $scanner = new ScannerInput(),
    ) {
    }

    /**
     * The code of the data in a symbology, `ean13` by default, as inline SVG.
     *
     * @param string|Symbology     $symbology a symbology or its value: `ean13`, `ean8`, `upca`, `upce`, `isbn10`,
     *                                        `isbn13`, `code128`, `gs1-128`
     * @param array<string, mixed> $options   the configured options to override for this code — `module_width`,
     *                                        `bar_height`, `quiet_zone`, `text`, `font_size`, `dark`, `light` — and
     *                                        `title`, what screen readers announce
     *
     * @throws InvalidBarcode when the data does not fit the symbology
     * @throws InvalidOption  when the symbology is unknown or an option is unknown or out of its range
     */
    public function svg(string $data, string|Symbology $symbology = Symbology::Ean13, array $options = []): string
    {
        $unknown = array_diff(array_keys($options), self::OPTIONS);

        if ([] !== $unknown) {
            throw InvalidOption::of('option of a barcode', 'one of '.implode(', ', self::OPTIONS), implode(', ', $unknown));
        }

        $title = $options['title'] ?? '';
        unset($options['title']);
        $o = [...$this->defaults, ...$options];

        $renderer = new SvgRenderer(new RenderOptions(
            $this->float($o['module_width']),
            null === $o['bar_height'] ? null : $this->float($o['bar_height']),
            null === $o['quiet_zone'] || \is_int($o['quiet_zone']) ? $o['quiet_zone'] : throw InvalidOption::of('quiet zone', 'a number of modules', get_debug_type($o['quiet_zone'])),
            true === $o['text'],
            null === $o['font_size'] ? null : $this->float($o['font_size']),
            \is_string($o['dark']) ? $o['dark'] : throw InvalidOption::of('dark colour', 'a colour written #rrggbb', get_debug_type($o['dark'])),
            \is_string($o['light']) ? $o['light'] : throw InvalidOption::of('light colour', 'a colour written #rrggbb', get_debug_type($o['light'])),
        ));

        return $renderer->render(Barcode::of(self::symbology($symbology), $data), \is_string($title) ? $title : '');
    }

    /**
     * What a scanner typed, with the configured prefix, suffix and stand-in for the group separator.
     *
     * @throws InvalidBarcode when the text cannot be read
     */
    public function read(string $raw): Scan
    {
        return $this->scanner->read($raw);
    }

    /**
     * @throws InvalidOption when the symbology is unknown
     */
    public static function symbology(string|Symbology $symbology): Symbology
    {
        return $symbology instanceof Symbology ? $symbology : (Symbology::tryFrom(strtolower($symbology)) ?? throw InvalidOption::of('symbology', 'one of '.implode(', ', array_map(static fn (Symbology $s): string => $s->value, Symbology::cases())), '"'.$symbology.'"'));
    }

    private function float(mixed $value): float
    {
        return \is_int($value) || \is_float($value) ? $value : throw InvalidOption::of('size of a barcode', 'a number of millimetres', get_debug_type($value));
    }
}
