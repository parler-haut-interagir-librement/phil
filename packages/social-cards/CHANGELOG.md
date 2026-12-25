# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/social-cards` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.4-alpha.

### Changed

- The development requirements name `phil/bench`, which runs the benchmarks.

### Security

- `TagReader` gives empty tags for a page whose tree would take too much memory or time, as `HtmlGuard` of
  `phil/safe-http` 0.6.0-alpha, now required, tells before the page is parsed. A page of 9 KiB without a `</head>`,
  250 formatting elements left open before 1,700 paragraphs, took 180 MiB and killed the process that made the preview
  of a link, which no `catch` sees; nested elements or attributes held it for minutes. A page in UTF-16 or ISO-2022-JP,
  whose tags cannot be counted, gives empty tags too.

## 0.1.3-alpha - 2026-12-22

### Changed

- Requires `phil/url` 0.2, the minor version published on 2026-12-15, and no earlier one.
- Accepts `phil/url` 0.3, the minor version its main branch opens, as well as 0.2.

## 0.1.2-alpha - 2026-12-01

### Security

- Requires `phil/url` 0.1.2-alpha, which reads a path as a browser opens it, so that `..` and its encodings no longer
  get past an allowed prefix; earlier versions are no longer accepted.

## 0.1.1-alpha - 2026-11-20

Cards drawn by ImageMagick, the text of Hebrew, Arabic and the scripts of India
shaped and laid out in its direction when ImageMagick is built with libraqm. A patch version and not a minor one:
nothing changes for a site that draws its cards with GD.

### Added

- `ImagickCardRenderer` and `ImagickTextMeasure`: the cards drawn through `ext-imagick` in the layout of
  `GdCardRenderer`, the text shaped and laid out in its direction when ImageMagick is built with libraqm — Arabic
  joined and from right to left, Hebrew from right to left, the vowel signs and conjuncts of the scripts of India in
  place —, as `ImagickCardRenderer::shapes()` tells; a title or subtitle from right to left aligned on the right
  margin; the images read by the coder of their type alone; an opaque PNG without dates, the same bytes for the same
  template and content; ImageMagick's version and libraqm in `version()`; a character the font lacks left out of the
  drawing, its width kept. `ext-imagick` is suggested. Tested with ImageMagick 7.1 with and without libraqm.
- `TextDirection`: the base direction of a text, from its first letter of a strong direction, within its first 1,024
  characters.
- The benchmark of the drawing by ImageMagick, where `ext-imagick` is installed.

## 0.1.0-alpha - 2026-11-12

### Added

- `ShareMetadata`: the title, description, canonical address, image, type, locale and alternate locales, site, author,
  published and modified times, and accounts on X and the fediverse of a page; texts put on one line and cut,
  addresses, locales and handles checked; `fromArray()` from the keys of a configuration or a template. `ShareImage`,
  `ShareType` and `TwitterCard`.
- `MetaTags` and `MetaTag`: the canonical link, the description, Open Graph, the `article:` tags of an article, the
  card of X and `fediverse:creator`, in that order, escaped for HTML.
- `CardTemplate`, `CardFont`, `CardImage` and `Color`: a declarative template of 1200×630 cards — background colour and
  image, accent band, logo, fonts and colours of the title and subtitle, margin, title sizes and lines —, its fonts read
  by phil/fonts, its images bounded, its fingerprint made of hashes rather than paths; `fromArray()`.
- `CardContent`, `LineBreaker`, `TextFitter` and `FittedText`: the title fitted by halving the range of its sizes, its
  lines broken by the rules of its language through ICU, a word wider than the card cut between two characters, the
  end cut with an ellipsis at the smallest size.
- `CardRenderer`, `TextMeasure` and `CardStore`, the ports of the drawing; `GdCardRenderer` and `GdTextMeasure`, the
  drawing with GD and FreeType, deterministic, as an opaque PNG at the highest compression.
- `CardGenerator`, `GeneratedCard` and `Fingerprint`: each card drawn once, under a fingerprint of the renderer, the
  template and the content; `DirectoryCardStore`, written atomically, and `InMemoryCardStore`.
- `TagReader` and `PageTags`: the title, canonical link and `<meta>` tags of a page of another site, bounded in bytes,
  tags, values and lengths; `LinkPreview`, the card of a link from them; `TagCheck`, `Finding` and `Severity`, what is
  missing or wrong.
- `LinkPreview` shows a link under the address of the page read: its `og:url` or canonical link replaces it only on
  the same host and port, so that a page cannot pass for another site; every address read in a page, and every
  address of a kept preview, goes through phil/url, which refuses an IP address, `localhost` and credentials.
- `CardImage` refuses an image above 16,777,216 pixels in all, read in its header before GD decodes it.
- The texts put on one line lose their invisible formatting characters, the controls of the direction of the text
  first, but for the zero-width joiner and non-joiner.
- `LinkFinder`: the links of a plain text, in order and once, without the punctuation that follows them nor a closing
  parenthesis or bracket they did not open, bounded in bytes, length and count; `first()`, the link a message
  previews.
- `SocialCardsException`, `InvalidShareMetadata`, `InvalidCardTemplate` and `CardRenderingFailed`.
- The benchmarks of the drawing and of the reader, and the fuzz targets of the reader and of `LinkFinder`.
- The scope of the drawing with GD written down: the scripts it draws, and those it cannot shape.
- `BoxFont`, the font of boxes the tests write, with the ellipsis and the guillemets the fixture font lacks.
- The documentation in `doc/`, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
