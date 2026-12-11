# Installation

```sh
composer require phil/mind-map
```

The package needs PHP 8.5 or later, with the dom and libxml extensions for OPML and Freeplane files, mbstring for the
length of texts and sodium, bundled with PHP, for the fresh ids. It depends on `phil/json-canvas`, for the canvas
layout, and `phil/ujo`, for the UJO outline.
