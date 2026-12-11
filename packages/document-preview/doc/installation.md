# Installation

```sh
composer require phil/document-preview
```

The package needs PHP 8.5 or later. The renderer, the previews and their stores need nothing else.

## The Gotenberg generator

`GotenbergPreviewGenerator` converts and draws through a Gotenberg 9 service, with the client of `phil/paged-media`:

```sh
composer require phil/paged-media symfony/http-client
```

It also needs `ext-zip`, to unpack the page images Gotenberg sends in a ZIP. In development, `phil-dev services` starts
Gotenberg; elsewhere, `docker run --rm -p 3000:3000 gotenberg/gotenberg:9`.

## The scripted viewer

The Stimulus controller ships in `assets/` and is registered by Symfony UX like the others. With AssetMapper:

```sh
php bin/console importmap:require pdfjs-dist
```

Serve `pdfjs-dist/build/pdf.worker.min.mjs`, of the same version, and give its address to `DocumentPreviewRenderer`.
