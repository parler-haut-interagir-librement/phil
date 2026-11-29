# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `FieldLayout` | A layout: its tabs, its context variables, its placements by handle, its rules for the browser, its definition and its type check. |
| `Tab` | A tab: its name, its label, its placements and their rows of four quarters. |
| `Placement` | A field placed in a tab: its handle, width, texts, conditions and whether it is always saved. |
| `Width` | The width of a placement in quarters: `Quarter`, `Half`, `ThreeQuarters`, `Full`. |
| `FieldSet` | Placements imported into tabs under a prefix. |
| `ArrayLayoutReader` | Reads a layout from its definition as arrays, strictly and within bounds. |
| `AttributeLayoutReader` | Reads the layout a class declares by attributes. |
| `Attribute\LayoutTab` | Declares a tab of a class's layout. |
| `Attribute\Place` | Places a property's field in a tab of its class's layout. |
| `LayoutJudge` | Decides a submission on the server. |
| `Decision` | The state of every placement, the handles to validate and the values to write. |
| `PlacementState` | What a placement is for one submission: `Editable`, `ReadOnly`, `Hidden`. |
| `Exception\FieldLayoutExceptionInterface` | Every exception of the package. |
| `Exception\InvalidLayout` | A layout the package refuses to build, naming its placement. |
