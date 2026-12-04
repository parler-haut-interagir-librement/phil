# Twig

`barcode()`, a function and a filter, draws the code of a text in a symbology, `ean13` by default, as inline SVG:

```twig
{{ barcode('4006381333931') }}
{{ product.isbn|barcode('isbn13', {module_width: 0.264, title: product.title}) }}
{{ barcode('(01)09506000134352(10)' ~ lot, 'gs1-128', {text: false}) }}
```

The symbologies are `ean13`, `ean8`, `upca`, `upce`, `isbn10`, `isbn13`, `code128` and `gs1-128`; their data is
described in phil/barcode's documentation on codes. The options override the configured ones for this code:

| Option | What it sets |
|---|---|
| `module_width` | The width of the narrowest bar, in millimetres. |
| `bar_height` | The height of the bars, in millimetres. |
| `quiet_zone` | The light modules on each side. |
| `text` | Whether the legend is drawn. |
| `font_size` | The height of the legend, in millimetres. |
| `dark`, `light` | The colours, `#rrggbb`. |
| `title` | What screen readers announce; the symbology and the legend, `EAN-13 4006381333931`, by default. |

The SVG is built by the library: sized in millimetres for print, with `role="img"` and a `<title>`, every text in it
escaped for XML. Twig prints it as it is. Data that does not fit the symbology raises phil/barcode's `InvalidBarcode`,
and an unknown or out-of-range option its `InvalidOption`, both wrapped in Twig's `RuntimeError`.

Before printing a sheet of labels, phil/barcode's `LabelFit` checks that a code fits its label and will scan.
