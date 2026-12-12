# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Keep the boards in a database | Implement `WhiteboardStore`: `save()` keeps a board only if the stored version is still the one before, an absent board counting as version 0, as a conditional `UPDATE … WHERE version = ?` does |
| Send the updates another way than Mercure | Implement `WhiteboardUpdates` |
| Change the topic of a board | Give `MercureWhiteboardUpdates` a topic with `{id}` |
| Bound the boards otherwise | Give `Collaboration`, `Operations`, `WhiteboardFile::decode()`, `SvgExport` and `PngScene` the same `Limits` |
| Draw the exports in your theme's colors | Give `SvgExport` a `Palette` |
| Keep data of your own on a card | Use a field named with a prefix, as `phil/json-canvas` explains; it rides along with the card |
