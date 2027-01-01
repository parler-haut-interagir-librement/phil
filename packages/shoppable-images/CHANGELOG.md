# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/shoppable-images` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.1-alpha.

### Fixed

- On a phone, a card keeps its height while the bars of the browser come and go: it is measured in `svh`, as the panels of
  `phil/ux-css` are, no longer in `dvh`.

## 0.1.0-alpha - 2026-12-26

### Added

- Shoppable images: `ShoppableImage`, its `Hotspot`s placed at a `Position` in hundredths of a percent of the image,
  and `InvalidShoppableImage` for what cannot be shown; at most 50 hotspots an image and 64 characters a SKU.
- `ProductCard`: a product's name, page address and formatted price; only `http(s)` addresses and paths of the site,
  without control characters.
- `AddToCart`: a form on the card and in the product list that posts a product to the application's cart, at a path of
  the site only.
- `ProductCards`, the interface the application implements, and `InMemoryProductCards`.
- `ShoppableImageRenderer`: one button per hotspot, named by its product, that opens its card in a native popover, and
  the list of the products under the image as the fallback; every text escaped, and the positions in data
  attributes, for a Content-Security-Policy without `unsafe-inline`.
- `ShoppableImageLabels`: the words the renderer adds, in English and in French.
- The `hotspots` Stimulus controller, which places the buttons on the image and each card beside its button, and its
  style sheet, with targets of at least 24 pixels.
- The editor of the hotspots: `HotspotEditorRenderer`, `EditedImage`, `HotspotDraft`, `HotspotProblem`,
  `SubmittedHotspots` and `EditorLabels`, in English and in French; plain fields without JavaScript, and the `editor`
  Stimulus controller for the markers, moved by pointer or arrow keys.
- The documentation in `doc/`, in English and French.
