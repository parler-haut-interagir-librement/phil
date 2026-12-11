# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Let several people write one map | Lease each topic with `phil/edit-lock-bundle`, the map the resource and the topic id the part, as [Usage](usage.md#several-writers) shows |
| Store a map | Keep `MindMapJson::encode()`, or `toArray()` in a JSON column; it is the one form that keeps every id and fold |
| Read a format of your own | Build the topics with `Topic::normalizeText()` and the `Topic` and `MindMap` constructors, which check the tree |
| Lay the canvas out otherwise | Change the boxes of the nodes `CanvasExport::toCanvas()` gives, with `withBox()`, or build a `Canvas` from `MindMap::topics()` |
| Draw the map as a picture | Draw it from the topics, and keep `OutlineHtml::render()` beside it as its text |
| Keep data of your own on a node of the canvas | Call `withExtra()` on it, with a name such as `my-app:weight` |
