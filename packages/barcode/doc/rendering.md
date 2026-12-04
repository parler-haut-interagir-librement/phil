# Rendering

## SVG

`Render\SvgRenderer` draws a `Barcode` as a standalone SVG image sized in millimetres, for print:

- a light background with the quiet zones;
- each dark run of modules a rectangle drawn with crisp edges;
- the guard bars of the EAN/UPC family reaching down into the legend, and the first and last digits of a UPC-A
  outside;
- the legend in a monospace font, and the `ISBN` line of a book over the bars;
- `role="img"` and a `<title>` that screen readers announce, the code's description unless a title is given.

Every text it writes is escaped for XML, its control characters made spaces.

```php
use Phil\Barcode\Barcode;
use Phil\Barcode\Render\RenderOptions;
use Phil\Barcode\Render\SvgRenderer;
use Phil\Barcode\Symbology;

$svg = new SvgRenderer(new RenderOptions(moduleWidth: 0.264, dark: '#1a1a1a'))
    ->render(Barcode::of(Symbology::Ean13, '4006381333931'), 'Rice, 1 kg');
```

`RenderOptions` sets the size and the colours:

| Option | Default | Range |
|---|---|---|
| `moduleWidth` | 0.33 mm, the EAN nominal | 0.1 to 2 mm |
| `barHeight` | the least the symbology's standard asks at that module width; 12.7 mm at least for Code 128 and GS1-128 | 2 to 200 mm |
| `quietZone` | the standard's on each side: 11 and 7 modules for an EAN-13, 7 and 7 for an EAN-8, 9 and 9 for a UPC-A, 9 and 7 for a UPC-E, 10 for Code 128 | 0 to 50 modules |
| `text` | `true` | |
| `fontSize` | eight modules, 1.5 mm at least | 1 to 20 mm |
| `dark`, `light` | `#000000`, `#ffffff` | `#rrggbb` |

The least bar height of the EAN/UPC family keeps its nominal proportions — 69.24 modules, 55.24 for an EAN-8 — since
GS1 discourages shortened bars; Code 128 and GS1-128 ask 15 % of the symbol's width, quiet zones included, and 6.35 mm
at least.

## The label check

Before a sheet of labels is printed, `Render\LabelFit::check()` measures the rectangle a code takes with the options
given, quiet zones and legend included, against the label, and lists what stands in the way of a scan:

| Problem | When |
|---|---|
| `QuietZoneTooNarrow` | a quiet zone is narrower than the standard asks |
| `BarsTooShort` | the bars are shorter than the standard asks at that module width |
| `ModuleTooNarrow` | the module is narrower than a till's scanner is sure to read: 0.264 mm for the EAN/UPC family, 0.25 mm for GS1-128, 0.19 mm for Code 128 |
| `TooWide`, `TooTall` | the code is larger than the label |

Every length is taken to the thousandth of a millimetre, finer than any printer places a dot: `$fit->width` and
`$fit->height` are given so, and bars that reach the least height at that precision pass.

```php
use Phil\Barcode\Render\LabelFit;

$fit = LabelFit::check($barcode, $options, labelWidth: 38.0, labelHeight: 21.0);

if (!$fit->fits()) {
    // $fit->problems, $fit->width, $fit->height
}
```

## PNG

`Render\PngRenderer` draws the bars and the quiet zones as a PNG with PHP's GD extension, at a resolution from 72 to
2400 dots per inch, each module a whole number of pixels so that no bar blurs; `modulePixels()` gives that number. The
legend is left to the SVG, GD's own fonts being too coarse for print. An image wider than 20 000 pixels is refused.
