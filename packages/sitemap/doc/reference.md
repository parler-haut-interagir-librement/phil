# Reference

## Pages

| Type | Kind | Role |
|---|---|---|
| `Url` | `final readonly class` | A page: `loc`, `lastmod`, `changefreq`, `priority`, `alternates`, `images`; `withImages($images)` keeps only the images given |
| `ChangeFrequency` | enum | `always`, `hourly`, `daily`, `weekly`, `monthly`, `yearly`, `never` |
| `Alternate` | `final readonly class` | The same page in another language: `hreflang` and `href` |
| `Image` | `final readonly class` | An image the page shows, by its address |
| `InvalidSitemap` | `InvalidArgumentException` | What a sitemap cannot hold |

| Rule | |
|---|---|
| An address — page, alternate, image, file | absolute, HTTP or HTTPS, 2048 characters at most, read by phil/url as a browser reads it; no user name or password, no IP address, no host of a single name; `localhost` and `.localhost` only with `allowLocalhost: true`; kept in its canonical form |
| A priority | 0.0 to 1.0, in steps of 0.1, written with one decimal |
| A page's images | 1000 at most |
| A `hreflang` | a language, maybe followed by a script or a region — `fr`, `fr-CA`, `zh-Hant-TW` — or `x-default`; `fr_CA` is written `fr-CA` |

Search engines expect a page's alternates to list every language of the page, its own included.

`lastmod` is when the content of the page last changed in a way a reader would notice. Google reads it only when it
proves accurate over time, and ignores `changefreq` and `priority`, kept for the other engines: give the date the page
keeps — its `updatedAt` —, never the time the sitemap is built, which would move at each crawl. It is written as W3C
Datetime with the offset of its date: a page changed at 9:15 in Toronto in winter is `2026-01-15T09:15:00-05:00`.

`withImages($images)` gives the same page with the images given only — those a site may still list when a folder
becomes private —, under the same limit of 1000.

`Url::$loc`, `Alternate::$href` and `Image::$loc` hold the address as phil/url writes it: `HTTPS://Example.COM/a/../b`
is `https://example.com/b`, `https://bücher.example/` is `https://xn--bcher-kva.example/`. An address with a user name
is refused, since `https://example.com@evil.example/` leads to evil.example; so is one whose host is an IP address or
a single name, which no search engine reaches, `localhost` and the names under `.localhost` included. On a development
machine and in tests, pass `allowLocalhost: true` to `Url`, `Alternate`, `Image` and `XmlWriter::index()`: they then
take `http://localhost:8000/` and `http://app.localhost/`, never `http://127.0.0.1/`.

## Sections and files

| Type | Kind | Role |
|---|---|---|
| `UrlContainer` | interface | `add(Url, string $section)` |
| `UrlProvider` | interface | `provide(UrlContainer, ?string $section)`: adds the pages of a part of a site |
| `Sitemap` | `final class`, a `UrlContainer` | The pages by section; `sections()`, `files()`, `checkSection()`, `sectionNamed()` and `sectionOfFile()` |

A section is 1 to 64 lowercase letters, digits, hyphens or underscores, starting with a letter or a digit, and not
ending in an underscore and digits (`news_1`), which name the numbered parts of a section. A
`Sitemap` built for one section keeps only that one's pages; a provider asked for one section may skip the others so
as not to load them.

`files($perFile, $maxBytes)` gives each file its name: the section's own — `news` — when its pages fit one file,
numbered parts — `news_0`, `news_1` — when they do not. A file holds 50,000 pages (`Sitemap::MAX_PER_FILE`) and
52,428,800 bytes of XML, uncompressed (`Sitemap::MAX_BYTES`, the protocol's 50 MB), at most; smaller limits may be
given. A file is closed before the page that would take it past either: the bytes are those `XmlWriter::urlset()`
writes, so long addresses, encoded accents, alternates and images reach them long before the pages. A page heavier than
`$maxBytes` on its own still has a file, alone.
`Sitemap::sectionOfFile($name)` reads the section back from a file's name: `news` for `news` and for `news_1`.
`Sitemap::sectionNamed($key)` gives a provider the section of a key of its own that may end in an underscore and
digits — a kind of content, a genre —: that underscore becomes a hyphen, `news_2026` gives `news-2026`.

## XML

`XmlWriter::urlset($urls)` writes a file: `XmlWriter::URLSET_START`, then each page as `XmlWriter::url($url)` writes it
— its `<loc>`, then what it knows of `<lastmod>`, `<changefreq>` and `<priority>`, one `<xhtml:link rel="alternate">`
per alternate and one `<image:image>` per image —, then `XmlWriter::URLSET_END`.
`XmlWriter::index($files)` writes the `sitemapindex`: the address of each file and the latest `<lastmod>` of its
pages, when one has any. Text is escaped for XML.
