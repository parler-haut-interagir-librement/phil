# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Read the price, weight or discount of a store's own codes | Describe the store's layouts with `VariableMeasure\Layout` and pass them to `VariableMeasureReader`, in the order they are tried |
| Draw a code another way | Read `Barcode::$modules`, `$guards` and `$legend`, placed in modules, and scale them; `RenderOptions` gives the quiet zones and heights the standards ask |
| Check a label before printing | Call `Render\LabelFit::check()` with the label's size |
| Read a scanner with a prefix, a suffix or a stand-in for the group separator | Build a `Scanner\ScannerInput` with them, once, and share it |

The classes are final: they are composed, not extended. Every exception implements `Exception\BarcodeException`.
