# Installation

```sh
composer require phil/barcode
```

The package needs PHP 8.5 or later and phil/url, which reads the web addresses of GS1 Digital Links by the WHATWG URL
Standard. It has no other dependency and calls no service.

`Render\PngRenderer` draws with PHP's GD extension, which the package suggests without requiring it:
`PngRenderer::isAvailable()` says whether it is loaded, and `render()` refuses with `InvalidOption` when it is not. SVG
needs nothing.

Every class is immutable or stateless: a renderer, a scanner reader or a reader of store codes is built once and shared
by every request of a long-running worker. The table of GS1 application identifiers is built once per process.
