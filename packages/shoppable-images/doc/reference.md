# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `ShoppableImage` | An image, its text alternative, its size, and its hotspots in reading order. |
| `Hotspot` | An object of the image that leads to a product, named by its SKU. |
| `Position` | Where a hotspot sits, in hundredths of a percent of the image; `percent()` takes percents. |
| `ProductCard` | A product's name, page address, formatted price and form to add it to the cart. |
| `AddToCart` | Where that form posts, and its hidden fields. |
| `ProductCards` | The interface that gives the cards of an image's SKUs. |
| `InMemoryProductCards` | Product cards given once. |
| `ShoppableImageRenderer` | Writes the HTML of an image: buttons, native popovers and product list. |
| `ShoppableImageLabels` | The words the renderer adds, in English, French or the application's translations. |
| `Editor\EditedImage` | An image in the editor, with hotspots to place or to correct. |
| `Editor\HotspotDraft` | A hotspot as its fields were typed, with its problems. |
| `Editor\HotspotProblem` | Why submitted hotspots cannot be kept. |
| `Editor\HotspotEditorRenderer` | Writes the fields that place the hotspots of an image. |
| `Editor\SubmittedHotspots` | Reads what the editor sends: valid hotspots, or drafts to show again. |
| `Editor\EditorLabels` | The words of the editor, in English, French or the application's translations. |
| `Exception\InvalidShoppableImage` | An image, a hotspot or a card that cannot be shown as given. |

| Stimulus controller | Role |
|---|---|
| `phil--shoppable-images--hotspots` | Places the buttons on the image, and each card beside its button. |
| `phil--shoppable-images--editor` | Adds, drags, moves and reorders the hotspots of the editor. |
