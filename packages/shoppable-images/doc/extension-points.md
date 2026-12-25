# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Give the products of an image | Implement `ProductCards`: one call for all the SKUs of an image, a SKU left out is not shown |
| Add a product to the cart from its card | Give its `ProductCard` an `AddToCart` with the address and fields of the application's cart |
| Change or translate the words | Build `ShoppableImageLabels` and `EditorLabels` with the application's translations |
| Style the image and the editor | Write CSS for the `shoppable-image` and `shoppable-editor` classes, over the package's style sheets or in their place |
