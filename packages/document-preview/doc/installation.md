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

Use Gotenberg 9.13.0 or later: before it, a crafted document could make the server call addresses of its choice. The tag
`gotenberg/gotenberg:9` follows the latest 9, but an image already downloaded stays as it was: run
`docker pull gotenberg/gotenberg:9`.

## The scripted viewer

The Stimulus controller ships in `assets/` and is registered by Symfony UX like the others. With AssetMapper:

```sh
php bin/console importmap:require 'pdfjs-dist@^6.2.108'
```

PDF.js has a vulnerability before 6.2.108 (CVE-2026-16633). Serve `pdfjs-dist/build/pdf.worker.min.mjs`, of the very
same version — PDF.js refuses another —, and give its address to `DocumentPreviewRenderer`. PDF.js 6 asks for more
recent browsers than 5: where it does not run, the page images and the link stay.
