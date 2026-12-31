# Formats and URLs

## Formats

A format is a variation of an image the application declares by name: the transformations applied one after the
other, the quality of the lossy file types, from 1 to 100, and the narrower widths it is also rendered at, for a
`srcset`. The name `original` is kept for the file itself, converted whole to another type.

```yaml
phil_media:
    formats:
        thumbnail: { width: 320, height: 320 }                     # a box: one thumbnail transformation, crop
        hero:      { width: 1600, height: 900, mode: fit, quality: 70, widths: [480, 960] }
        card:
            quality: 75
            widths: [320, 640]
            transformers:
                - { type: crop, width: 1200, height: 800 }          # around the focal point
                - { type: widen, width: 960 }
                - { type: expand, width: 960, height: 720, background: '#ffffff' }
    original:
        quality: 80
        widths: [640, 1280]
```

A box, `width` and `height` with an optional `mode`, is a single `thumbnail` transformation. With `transformers`, the
box is ignored and the list is applied in order. Each transformation sees the image as the previous one left it, its
focal point carried along, and every size is 1 to 8000 pixels:

| `type` | Keys | The image |
|---|---|---|
| `thumbnail` | `width`, `height`, `mode` | `crop` covers the box and cuts what overflows around the focal point; `fit` stays inside it whole |
| `crop` | `width`, `height`, `x`, `y` | A part of the image, unscaled, at `x`, `y` or centred on the focal point; never larger than the image |
| `resize` | `width`, `height`, `upscale` | The whole image at this size, its proportions not kept |
| `widen` | `width`, `upscale` | The whole image at this width, its proportions kept |
| `heighten` | `height`, `upscale` | The whole image at this height, its proportions kept |
| `expand` | `width`, `height`, `x`, `y`, `background` | The image on a canvas at least this large, unscaled, at `x`, `y` or centred; the margin transparent, or `#rrggbb` |

No transformation enlarges an image unless it says `upscale: true`: a 40 × 40 image in a 100 × 100 thumbnail comes
out 40 × 40. In PHP, the same formats are `ImageFormat::of()` for a box and `ImageFormat::transforming()` for a list
of `Transform\Transformer`s — `Thumbnail`, `Crop`, `Resize`, `Widen`, `Heighten`, `Expand` —, which
`Transformers::fromDefinition()` also reads from an array. `ImageFormat::apply()` computes the size and focal point a
format gives an image without drawing it.

The `widths` of a format are rendered on request too: `atWidth(480)` is the format followed by a `widen` to 480
pixels, never enlarged. The quality is that of WebP, AVIF and JPEG; PNG is lossless.

## The focal point

```php
$library->focus($media, 0.3, 0.4);   // 0 to 1, across and down; 0.5, 0.5 by default
```

`MediaLibrary::focus()` saves the medium and, when the point moves by a hundredth or more, deletes the renderings
made around the previous one. `Media::focus()` alone only changes the entity: renderings around the old point then
stay in the storage until the medium is deleted.

A `thumbnail` that crops and a `crop` without a position keep the focal point as near their centre as the image
allows; `RenderBox::fill()` computes the part a thumbnail keeps and the size it renders.

## Rendering

`MediaLibrary::rendered($media, 'thumbnail', 'avif')` renders a format on first request and keeps it under
`formats/{id}/{version}/{format}-{x}-{y}-{fingerprint}.{type}`, where `x` and `y` are the focal point in hundredths:
moving the focal point renders anew. A rendering is kept under the fingerprint of its format, its transformations and
its quality, so a format changed in the configuration renders anew on the next request; one more width renders none of
the others again. A narrower width is kept as `{format}-{x}-{y}-{fingerprint}@{width}.{type}`. Renderings of a former
format stay in the storage until the medium is replaced, deleted, or its focal point moves. `MediaController` renders a
missing one when its URL is first requested, so nothing is rendered ahead of time. `MediaLibrary::replace()` deletes the
renderings of the previous version, whose URLs answer `404`, and `MediaLibrary::focus()` those around the previous focal
point. A document that is not an image, a format that is not declared, a width the format does not list, or a type other
than `webp`, `avif`, `jpeg` and `png` is refused.

Every rendering is drawn from the original, never from another rendering: a WebP or an AVIF is not a JPEG compressed
twice. `GdImageProcessor` draws each transformation with GD, transparency kept, and encodes the result. For WebP and
AVIF it hands a lossless PNG to the reference encoders, `cwebp` and `avifenc`, when they are installed: they compress
better than GD at the same quality.

```yaml
phil_media:
    encoders:
        webp: auto      # cwebp when found on the PATH, else GD
        avif: /opt/homebrew/bin/avifenc   # this binary; "gd" for GD
```

`BinaryEncoder` runs the binary without a shell on two files of a private temporary directory, for a minute at most,
and removes them afterwards; an encoder that fails is an `InvalidMedia`, and its URL a `404`.

`GdImageProcessor` reads an image's dimensions before decoding it, and refuses one whose width times height passes
`max_pixels`, 25 million by default: a PNG of a few hundred kilobytes can hold an image whose decoding takes
gigabytes. Such an image is still uploaded and served as it is; its formats answer `404`. So does a format whose steps
would draw a canvas larger than `max_pixels`, refused before the image is decoded: a sliver of an image widened with
`upscale`, or set on a large `expand` canvas, is small to upload and large to draw.

### Rendering with libvips

```yaml
phil_media:
    processor: auto        # libvips when found on the PATH, else GD; "vips" requires it; "gd", the default
    vips_binary: ~         # the path of vips, with vipsheader beside it; ~, searched on the PATH
```

`VipsImageProcessor` renders with libvips through its command-line tools, `vips` and `vipsheader`, along the same steps
as GD: libvips streams an image in tiles instead of decoding it whole, so a large photo takes a fraction of the memory.
Each step is a crop (`extract_area`), a scale (`resize`) and a placement on a canvas (`embed`), on files in the native
format of libvips in a private temporary directory, removed afterwards; the result is saved at the format's quality,
without metadata ([what is written back](#metadata-of-the-renderings)). Only a JPEG, PNG, GIF, WebP or AVIF image that
passes `max_pixels`, itself and every canvas its format draws, reaches libvips, so that none of its other loaders reads an upload; each tool runs without a shell,
with `VIPS_BLOCK_UNTRUSTED` set, for a minute at most. With `processor: vips` and no `vips` found, the processor fails
on its first use with `InvalidMedia`.

## Orientation

A phone keeps a photo as its sensor read it and notes how it was held. A rendering is the picture upright: its format,
its crop and the focal point all count from that picture, never from the pixels as the file keeps them.

| Type | Where the orientation is read |
|---|---|
| JPEG, PNG, WebP | the `Orientation` tag of its EXIF, 1 to 8; any other value is upright |
| AVIF | the `irot` and `imir` properties of its main image; its EXIF orientation is not applied, as the format asks |

The photos kept by a version before 0.8.0 are corrected by a command: see [Photos kept on their
side](library.md#photos-kept-on-their-side).

## Metadata of the renderings

A rendering carries no metadata of the original: EXIF, its GPS position and camera serial number, the original's XMP
and IPTC, and comments are all left out, by GD, by libvips (`strip`) and by `cwebp` and `avifenc`.

One property is written back. When `phil/creation-disclosure` is installed and a medium declares how it was made —
`Media::disclose()` —, each of its renderings carries that digital source type in its XMP,
`Iptc4xmpExt:DigitalSourceType`, and nothing else:

```xml
<rdf:Description rdf:about=""
    xmlns:Iptc4xmpExt="http://iptc.org/std/Iptc4xmpExt/2008-02-29/"
    Iptc4xmpExt:DigitalSourceType="http://cv.iptc.org/newscodes/digitalsourcetype/trainedAlgorithmicMedia"/>
```

The reason is the marking of generated and edited media: Article 50(2) of the European Union's Artificial Intelligence
Act asks the provider of a generative system to mark its synthetic images in a machine-readable format, and a marking
that the first thumbnail strips marks nothing. The declared type is the one written; a retired type is written as its
replacement; a medium that declares nothing, or declares only an `AiDisclosure` through `license()`, gets no metadata
at all.

| File type | Where the packet goes |
|---|---|
| JPEG | An `APP1` segment after the `JFIF` header; other `APP1` segments, `APP13` and comments dropped; the ICC profile kept |
| PNG | An uncompressed `iTXt` chunk of keyword `XML:com.adobe.xmp` after `IHDR`; `eXIf`, `tIME` and other text chunks dropped |
| WebP | An `XMP` chunk in the extended format (`VP8X`), which a simple lossy or lossless image is given; `EXIF` chunks dropped |
| AVIF | A metadata item of type `application/rdf+xml` that describes the primary image, as HEIF carries XMP |

The packet is written after encoding, in PHP, whatever the processor, and is about 400 bytes. A file whose structure
the writer does not read is kept as rendered, without the property and without failing: an AVIF image with a box
sized to the end of the file, or extents without an offset field, which neither `avifenc`, libvips nor GD write. The
tiny previews of `placeholder` stay without metadata: they are blurred stand-ins inlined in the page, not the image.

Turning it on takes installing `phil/creation-disclosure`: the bundle then wires `CreationDisclosureSourceType` behind
the `DeclaredSourceType` port ([extension points](extension-points.md#declaredsourcetype)). A rendering marked with a
type is kept under a key of its own, so declaring a type, or changing it, renders the formats anew on their next
request; the renderings made before stay in storage until the next version or focal point of the medium deletes them.

### Data mining

The reservation of the text and data mining of a medium, article 4 of the EU directive 2019/790, joins the source type
in the same packet when the application puts a service behind the `DeclaredDataMining` port
([extension points](extension-points.md#declareddatamining)): the IPTC property "Data Mining", `plus:DataMining`, the
address of a term of the PLUS vocabulary, and, when given, "Other Constraints", `plus:OtherConstraints`, a language
alternative in `x-default`:

```xml
<rdf:Description rdf:about=""
    xmlns:Iptc4xmpExt="http://iptc.org/std/Iptc4xmpExt/2008-02-29/"
    xmlns:plus="http://ns.useplus.org/ldf/xmp/1.0/"
    Iptc4xmpExt:DigitalSourceType="http://cv.iptc.org/newscodes/digitalsourcetype/trainedAlgorithmicMedia">
  <plus:DataMining>http://ns.useplus.org/ldf/vocab/DMI-PROHIBITED-SEECONSTRAINT</plus:DataMining>
  <plus:OtherConstraints><rdf:Alt><rdf:li xml:lang="x-default">Ask first.</rdf:li></rdf:Alt></plus:OtherConstraints>
</rdf:Description>
```

A medium that reserves its mining without declaring how it was made carries the reservation alone. The public original
carries the same packet. The constraints are written up to 4,000 characters, those `phil/licensing-bundle` keeps, the
characters XML cannot hold left out. Declaring a reservation, or changing it, renders anew as a source type does; a
medium with a source type alone keeps the key it had.

## Signed URLs

```twig
{{ media_url(media) }}                       {# the file itself #}
{{ media_url(media, 'thumbnail') }}          {# WebP #}
{{ media_url(media, 'thumbnail', 'avif') }}
{{ media_url(media, 'thumbnail', 'avif', 480) }}   {# one of the format's narrower widths #}
{{ media_url(media, 'original', 'webp') }}         {# the file itself, converted #}
```

| Route | Path |
|---|---|
| `phil_media_original` | `/{id}/{version}/original` |
| `phil_media_format` | `/{id}/{version}/{format}.{type}` |
| `phil_media_format_width` | `/{id}/{version}/{format}@{width}.{type}` |

A URL carries an HMAC-SHA256 signature, under a key derived from the secret by HKDF-SHA256 under
`phil_media.url_signature`, of its path and, with `url_ttl`, of the moment it expires. That moment is
rounded up to a step, a tenth of `url_ttl` and an hour at most: every page rendered during one step hands out the
same URL, which a browser or a CDN can then keep, and a URL stays valid from `url_ttl` to `url_ttl` and one step.
`MediaController`
answers `404` to a URL that is not signed, was signed with another secret, has expired, names an old version or an
unknown medium, or asks for a format that is not declared: nobody reaches a file the application did not hand out.

The parameter `r` ends the address of a format, never the one of the file itself. It changes with the format and with
the focal point, so that a browser asks for the new image; it is not signed, and the server ignores it: the addresses
already handed out still work. The address given by Symfony UX Image follows the format, not the focal point. Empty the
cache of the HTML pages after changing a format, so that the new addresses are handed out.

Since the version is in the path, a response is kept: it is sent with
`Cache-Control: public, max-age=31536000, immutable, s-maxage=0` and an `ETag` of its path, focal point and declared
source type, of the fingerprint of the format or, for the file itself, of the type it is served as, so a browser keeps
it a year. A URL that expires is kept only until it expires: its `max-age` is the seconds it has left, and
`must-revalidate` forbids a cache to serve it stale past then, on an error of the origin among other times (RFC 9111,
5.2.2.2). A cache in front of the application must honour the directives: Symfony's `HttpCache` does.

A shared cache — a CDN, Symfony's `HttpCache` — keeps the file but asks the application again each time, with the
`ETag` (`s-maxage=0`, which implies `proxy-revalidate`, RFC 9111, 5.2.2.10). The application answers `304` after
checking the signature, the format and the medium, without reading the file, or `404` when one of them is gone: a medium
deleted, replaced or moved to the trash is cut at once from every URL it had, its formats, widths and expiring URLs
included, instead of being served for a year by the cache. A browser that already downloaded the file keeps its copy.
The expiry of a URL is read as the signer writes it, digits without a sign or a leading zero: `+17` or `017` is a
`404`, not another URL of the same signature.

The file itself is served under the name it was sent under, in `filename*`, with its ASCII slug in `filename` for the
browsers that ignore `filename*`, as `HeaderUtils::makeDisposition()` writes them. A browser shows it only when its type
runs no script on the site's origin: AVIF, GIF, JPEG, PNG, WebP, PDF, and the audio and video of browsers, listed in
`MediaController::INLINE_TYPES`. An alias such as `audio/x-wav` is sent under its usual name, `audio/wav`. Any other
file, an HTML page among them, is sent as `application/octet-stream` with `Content-Disposition: attachment`, so it is
downloaded. Every response carries `X-Content-Type-Options: nosniff`, and every one but a PDF
`Content-Security-Policy: sandbox`, which a browser's PDF viewer does not open.

Audio, video, PDF and other files are read as a stream, never held whole in memory, and one range of bytes asked for
with `Range` is answered with a `206`, so that a player moves inside a track without asking for all of it. `If-Range` is
compared with the `ETag`; a range past the end of the file is a `416`; several ranges at once get the whole file. A
proxy or a CDN in front of the application must let `Range` through. Symfony's `HttpCache` keeps no streamed response:
it asks for these files each time.

An SVG image is served as `image/svg+xml` when the library purifies SVG images — `phil/svg-sanitizer` installed and
`svg.purify` on, as it is by default —, so that a logo or an illustration shows in an `<img>`. It is purified again
the first time it is served, so that one kept before the purifier was turned on is served as safely as the others, and
the result is kept beside the formats of its version, `formats/{id}/{version}/purified.svg`, then read back: an
illustration of a few thousand paths takes a fraction of a second to purify, once. One the purifier refuses answers
`404`. It is sent with `Content-Disposition: attachment` and the sandbox: in an `<img>`, a
browser never runs a script of an SVG image nor loads what it references, and the attachment is ignored; opened
directly, the file is saved, not shown as a page of the site. Without a purifier, an SVG image is an
`application/octet-stream` attachment like any other file.

### Under the policy of user content

When `phil/browser-security-bundle` is enabled, its policy of user content decides instead, for the file itself and
for its formats. The types it shows inline — by default the raster images, the audio and video of browsers, and plain
text — are shown; every other file, a PDF among them unless the policy lists it, is sent as
`application/octet-stream` and downloaded. A purified SVG image keeps `image/svg+xml`, as an attachment: the policy
never shows an SVG inline. Every response carries the policy's headers: its own
`Content-Security-Policy`, `default-src 'none'; …; sandbox` by default, `X-Content-Type-Options: nosniff`, the
disposition with the name sent, `Cross-Origin-Resource-Policy`, `Referrer-Policy: no-referrer`,
`X-Permitted-Cross-Domain-Policies: none` and `X-Frame-Options: DENY`. The caching headers stay those above. The
policy is configured under `phil_browser_security.user_content`; nothing is to configure in this bundle.

## schema.org

`media_schema(media)` gives the medium as schema.org data — an `ImageObject` for an image, a `MediaObject`
otherwise —, built by `MediaSchema`:

| Property | Value |
|---|---|
| `contentUrl` | the original's signed URL, absolute |
| `name`, `description`, `creditText` | the title (else the file name), the alternative text, the credit |
| `license` | `https://spdx.org/licenses/<id>`; absent when all rights are reserved |
| `encodingFormat`, `width`, `height`, `dateModified` | the media type, the dimensions, the last change |
| `digitalSourceType` | the IPTC code of the AI disclosure: `trainedAlgorithmicMedia` when generated, `compositeWithTrainedAlgorithmicMedia` when assisted; absent otherwise |

```twig
<script type="application/ld+json">{{ media_schema(media)|json_encode(constant('JSON_UNESCAPED_SLASHES') b-or constant('JSON_HEX_TAG'))|raw }}</script>
```
