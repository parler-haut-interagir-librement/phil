# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Keep data of your own in a canvas | Call `withExtra()` on the canvas, a node or an edge, with a name such as `mind-map:folded` |
| Read the data of another application | Read the `extra` array of the canvas, the node or the edge, which keeps every field the format does not define |
| Handle a node type of your own | Read it as an `UnknownNode`, by its `type()` and its `extra` fields; it is written back as it was read |
| Show the files of file nodes | Resolve their paths yourself, only those whose `hasConfinedPath()` is true, within the canvas's folder |
| Turn the Markdown of text nodes into HTML or UJO | Pass `TextNode::$text` to your converter, such as `phil/markup` with `MarkupFormat::Markdown` |
