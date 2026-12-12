# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Scene` | The cards and edges of a canvas and the strokes over them; finding, adding, moving, erasing and restacking. |
| `Stroke` | A mark of ink: its kind, its points, the width of its pen and its color. |
| `StrokeKind` | Freehand, line, arrow, rectangle or ellipse. |
| `Point` | A point of the board, in integer units. |
| `Limits` | The bounds of a board, of a file and of an operation, and their checks. |
| `WhiteboardFile` | Reads and writes a board as a `.canvas` file. |
| `Operation\Operation` | One change a participant makes, the role it needs, and its form as sent. |
| `Operation\Operations` | Reads the operations participants send, as JSON, within the limits. |
| `Operation\DrawStroke` | Adds a stroke. |
| `Operation\PlaceNode` | Adds a card. |
| `Operation\UpdateNode` | Replaces a card. |
| `Operation\Connect` | Adds an edge. |
| `Operation\UpdateEdge` | Replaces an edge. |
| `Operation\Move` | Moves cards and strokes. |
| `Operation\Erase` | Erases cards, edges and strokes. |
| `Operation\Restack` | Brings an element to the front or sends it to the back of its layer. |
| `Operation\Clear` | Empties the board, for a facilitator. |
| `Operation\ReplaceScene` | Puts an imported scene in place of the board's, for a facilitator. |
| `Collaboration\Collaboration` | Applies the operations, the laser pointer and the presenter's view, and tells the participants. |
| `Collaboration\Participant` | Someone on a board: an opaque id and a role. |
| `Collaboration\Role` | Viewer, editor or facilitator. |
| `Collaboration\Whiteboard` | A board as stored: its id, its scene and its version. |
| `Collaboration\WhiteboardStore` | Where the application keeps its boards, saved under optimistic concurrency. |
| `Collaboration\InMemoryWhiteboardStore` | Boards kept for the time of a process. |
| `Collaboration\WhiteboardUpdates` | How the participants hear of what happens on a board. |
| `Collaboration\Change` | An operation applied, with the version it brought the board to. |
| `Collaboration\LaserPointer` | Where a participant points, never stored. |
| `Collaboration\Viewport` | The area of the board a view shows. |
| `Collaboration\PresenterView` | The view a facilitator leads the others to. |
| `Collaboration\FollowMode` | Once, continuously, or stop. |
| `Mercure\MercureWhiteboardUpdates` | Sends the updates of a board through a Mercure hub, privately, on its topic. |
| `Export\SvgExport` | Draws a board as a sanitized SVG image that carries it, and reads the board back. |
| `Export\PngScene` | Carries a board in a PNG image of it, and reads it back. |
| `Export\Palette` | The colors of the exports: the six presets, the ink, the outline, the paper and the text. |
| `Exception\CollabWhiteboardException` | Every exception the library throws. |
| `Exception\InvalidWhiteboard` | A scene, an operation or a file that breaks the format or goes past a limit. |
| `Exception\AccessDenied` | A participant asked for what their role does not allow. |
| `Exception\WhiteboardBusy` | The board kept changing while an operation was saved. |
