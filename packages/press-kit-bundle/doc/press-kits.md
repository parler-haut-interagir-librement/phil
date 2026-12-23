# Press kits

## A kit and its parts

A `PressKit` is found by its key, the last segment of its address: lowercase letters, digits and inner hyphens, 64
characters at most. Its parts follow the structure presskit() made common:

| Part | Type | Bounds |
|---|---|---|
| Name | text | 200 characters |
| Fact sheet | list of `Fact`: a label and its value | 80 and 500 characters |
| Description, history | text of several lines | 10,000 characters each |
| Features, awards | lists of texts | 300 and 200 characters |
| Logos | list of `Logo`: a medium, its `LogoVariant` — `light`, `dark`, `monochrome`, `icon` — and an optional label, such as `SVG` | 80 characters |
| Rules of use of the logos | text of several lines | 5,000 characters |
| Photos | list of `Photo`: a medium and an optional caption | 300 characters |
| Team | list of `Biography`: name, optional role, text, optional portrait | 120, 120 and 5,000 characters |
| Press releases | list of `PressRelease`, each with its own key | see below |
| What the press says | list of `Quote`: text, source, optional address | 1,000 and 200 characters |
| Links | list of `Link`: a label and an HTTPS address or a path of the site | 120 characters |
| Press contact | a name and an email address | 120 and 254 characters |
| Language | the tag of the language the texts are written in, such as `fr` or `fr-CA`; optional | |

Each list holds a hundred items at most. Texts are trimmed; a text on one line refuses line breaks and control
characters, a text of several lines keeps its line breaks as `\n`. A medium is the identifier of a medium of
`phil/media-bundle`, a lowercase UUID. Anything else is refused with `InvalidPressKit`.

```php
use Phil\PressKitBundle\Domain\Logo;
use Phil\PressKitBundle\Domain\LogoVariant;
use Phil\PressKitBundle\Domain\PressKit;
use Phil\PressKitBundle\Domain\PressRelease;

$kit = new PressKit(
    key: 'lantern',
    name: 'Lantern',
    published: true,
    logos: [new Logo($svg->id, LogoVariant::Dark, 'SVG'), new Logo($png->id, LogoVariant::Dark, 'PNG, 2000 px')],
    releases: [new PressRelease('launch', 'Lantern is out', $date, $text, embargo: $date)],
    language: 'en',
);
$store->save($kit);
```

A kit is immutable: to change it, build the new one — `PressKit::fromArray()` over `toArray()` is the shortest way —
and save it under the same key.

## Publication and embargo

`PressKits::shown()` gives a kit only once published, with its releases out of embargo, the newest first, those of the
same date by key; the kit it holds has no other release. A `PressRelease` keeps its date with the offset it was given,
so that the day shown is never another, and its embargo in UTC, both to the second; `isOut()` is true without an
embargo, or from its instant on. Before it, the release is neither shown, nor listed, nor put in the archive, and
`PressKits::release()` does not give it.

## The archive

`PressKitArchive::write()` writes the whole kit in one ZIP file:

| Entry | What it holds |
|---|---|
| `press-kit.md` | The kit in Markdown, its headings those of the option `archive.headings`; it ends with the credit and the license of each file |
| `releases/<date>-<key>.md` | Each release out of embargo |
| `logos/<n>-<variant>-<file>` | Each logo, numbered in the order of the page |
| `photos/<n>-<file>` | Each photo |
| `team/<n>-<file>` | The portrait of the n-th person |

The media are read through `KitFiles`. Past `archive.max_bytes`, `ArchiveFailed` is thrown and nothing is written: the
sizes the media library knows are added before any file is read, then those of the files served, since an image may be
converted. A medium that is gone is left out. File names keep their letters, digits, dots, hyphens and underscores only.

One file at a time is held in memory: PHP needs the size of the heaviest medium, a few times over for an image whose
metadata is stripped. The archive takes up to twice `archive.max_bytes` in the temporary directory, and it is made
again on each request that no cache answers: give the route `phil_press_kit_archive` a rate limit.

## The public pages

| Route | Path under the prefix | Answers |
|---|---|---|
| `phil_press_kit_page` | `/{key}` | The page of the kit, rendered by the template of the option `template` |
| `phil_press_kit_archive` | `/{key}/press-kit.zip` | The archive, downloaded |
| `phil_press_kit_file` | `/{key}/media/{medium}` | The file of a medium the kit names |

A kit not published, an unknown key and a medium the kit does not name all answer 404. A file is served as
`MediaLibrary::publicOriginal()` gives it — an image stripped of its metadata —, with `X-Content-Type-Options: nosniff`
and a Content Security Policy that runs nothing; a PNG, JPEG, WebP, AVIF or GIF image is shown inline, an SVG or any
other file is downloaded. The page itself lists links to the files, each followed by the credit and the license its
medium has in `phil/media-bundle`: stripped of its metadata, a file no longer says them. The pages may be kept five minutes by a browser or a proxy.

### The language of the page

The headings and the labels are in the language of the request. The texts of the kit are marked with its own language,
`lang`, when it says it, so that a screen reader reads a French kit in French on an English page.

### Structured data

`kit.html.twig` describes the releases it shows as schema.org `NewsArticle` items, in one
`<script type="application/ld+json">` after them: headline, date, dateline, summary as `description`, text as
`articleBody`, the language of the kit or else of the request, and the kit as both author and publisher. Each article is the fragment
`#release-<key>` of the page it is read on, without its query string. A release under embargo is never in it. The JSON
escapes `<`, `>`, `&` and quotes, so no text of a release can close the element. `ShownPressKit::newsArticles()` gives
the same JSON to a template of the application.

## The erasure of a person

`PressKits::erasePerson()` removes the biographies of a person, their name compared without case and around its
spaces, from every kit, and gives the number of kits changed. The portrait stays a medium of `phil/media-bundle`,
deleted there if it must be.
