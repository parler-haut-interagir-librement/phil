# Installation

```sh
composer require phil/collab-whiteboard
```

The package needs PHP 8.5 or later, with the dom and libxml extensions for the SVG export, and the sodium extension,
bundled with PHP, for the fresh ids. It depends on `phil/json-canvas`, the format of the boards, and
`phil/svg-sanitizer`, which every SVG export goes through.

To send the changes to the participants through a Mercure hub, install `symfony/mercure` as well and build a
`MercureWhiteboardUpdates` on its hub:

```sh
composer require symfony/mercure
```

The application keeps the boards: it implements `WhiteboardStore` on its database, or uses `InMemoryWhiteboardStore`
for boards that need not outlive a process.
