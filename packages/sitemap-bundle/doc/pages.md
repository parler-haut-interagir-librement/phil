# Pages

Three sources make the pages of the sitemap, in this order: the routes, the providers, the listeners of the populate
event.

## The route option

```php
#[Route('/', name: 'home', options: ['sitemap' => true])]
#[Route('/contact', name: 'contact', options: ['sitemap' => [
    'priority' => 0.8,
    'changefreq' => 'never',
    'lastmod' => '2025-02-07 21:00:00',
    'section' => 'pages',
]])]
```

```yaml
generator_names:
    path: /generators/names
    options:
        sitemap: { priority: 0.8, changefreq: yearly, lastmod: '2023-12-19 23:00:00', section: generators }
```

| Key | Default | |
|---|---|---|
| `priority` | `defaults.priority` | 0.0 to 1.0, in steps of 0.1 |
| `changefreq` | `defaults.changefreq` | as the protocol spells it |
| `lastmod` | `defaults.lastmod` | `now`, or a date read in the clock's time zone ([Last modification](#last-modification)) |
| `section` | `default_section` | |

`true` takes every default; `false`, or no option, leaves the route out. The page is the route's absolute URL, so the
route must make a URL without parameters: one that needs some — `/news/{slug}` — gives its pages with a provider. The
locales of a localized route are each a page, with every locale as an alternate. Every route is read whatever
section is asked for, so a bad option shows at once: an unknown key, a word where a number goes, an unknown
`changefreq`, a date that is none, a route that needs parameters — each is an `InvalidRouteOption` naming the route.

## Last modification

`lastmod` is the date the content of the page last changed in a way that matters to a reader: a new text, a new
price, not a counter of views nor a footer that moved. Google reads it only when it proves accurate over time, and
ignores `changefreq` and `priority`, which the bundle still writes for the other engines. A date that moves at each
crawl teaches a search engine to ignore all the dates of the site.

So `lastmod: now` on a route is the moment the container was built — the last deployment, as `cache:clear` builds it —
in the clock's time zone, not the time of the request: the page of a route changes with the code, and two crawls
between deployments read the same date, the same XML, and the same `ETag`, so the second gets a `304`. A provider gives
the date it keeps of each record, its `updatedAt`, never the time it builds the sitemap.

Each date is written as W3C Datetime with its offset, the one Google asks for: a page changed at 9:15 in Toronto in
winter is `2026-01-15T09:15:00-05:00`. A date given without a time zone — `lastmod: '2026-11-01'` — is read in the
clock's.

## Providers

```php
final readonly class NewsUrlProvider implements UrlProvider
{
    public function __construct(private NewsRepository $news, private UrlGeneratorInterface $urls) {}

    public function provide(UrlContainer $urls, ?string $section): void
    {
        if (null !== $section && 'news' !== $section) {
            return;
        }

        foreach ($this->news->published() as $news) {
            $urls->add(new Url($this->urls->generate('news_show', ['slug' => $news->slug], UrlGeneratorInterface::ABSOLUTE_URL), $news->updatedAt, ChangeFrequency::Never), 'news');
        }
    }
}
```

A service that implements `Phil\Sitemap\UrlProvider` is tagged `phil_sitemap.url_provider` when autoconfigured,
with `after: RouteUrlProvider::class`, so that the pages of the routes come first; a bundle tags its own, and names
`RouteUrlProvider::class` in the tag's `after` to keep that order. Asked for one section, a provider may return
early: the container keeps only that section anyway.

## Images of private folders

An image whose folder, or gallery, becomes private leaves the sitemap at once, though the image itself is still
published: a service implementing `Phil\SitemapBundle\Contract\ImageVisibility` is asked of every image a provider or a
listener adds, and an image it does not hold public is dropped from its page, which stays.

```php
final readonly class GalleryImages implements ImageVisibility
{
    public function __construct(private Galleries $galleries) {}

    public function isPublic(string $location): bool
    {
        // Every folder of the path, up to the root: a private parent hides the images of its public children.
        return $this->galleries->isPublicPath(parse_url($location, PHP_URL_PATH));
    }
}
```

It is tagged `phil_sitemap.image_visibility` by autoconfiguration. With several, an image stays only when each holds it
public. The check runs on the pages of every source — routes, providers, listeners, other bundles —, so a provider
written without it lists no private image.

## The populate event

```php
#[AsEventListener]
public function __invoke(PopulateSitemap $event): void
{
    $event->urls->add(new Url('https://example.com/contact'), 'pages');
}
```

`$event->section` is the section asked for, or `null` for all of them.

## Pages left out of the sitemap but published

An editor may keep a page online — a campaign page reached by its link — while leaving it out of the sitemap. Its record
implements `Phil\SitemapBundle\Contract\ExcludableFromSitemap`, and `isExcludedFromSitemap()` gives the editor's choice;
`SitemapRecords::add()` and `PopulateSitemap::addRecord()` leave the page out when it is `true`. A route does the same
with `sitemap: false`, or no option.

The choice acts on the sitemap file only: the page stays published, linked and indexable, with no `noindex`. The form
that sets it says so — "Leave out of the sitemap: the page stays online and search engines may still find it by its
links". To keep a page out of search engines, the record implements `HasIndexingConsent` instead (below).

## Records kept out of search engines

A page about a person — a profile, a listing in a directory, a post signed with a name — stays out of the sitemap when
that person keeps it out of search engines. The record implements `HasIndexingConsent` of phil/indexing-consent
(suggested): `not_indexed` and `unlisted` leave its page out, `listed` adds it. Add such a page through the record, from
a listener or from a provider:

```php
#[AsEventListener]
public function __invoke(PopulateSitemap $event): void
{
    foreach ($this->members->public() as $member) {
        $event->addRecord($member, new Url($this->urls->generate('member_show', ['slug' => $member->slug], UrlGeneratorInterface::ABSOLUTE_URL)), 'members');
    }
}

// In a provider, which receives the container only:
SitemapRecords::add($urls, $member, new Url($location), 'members');
```

Both return whether the page was added. A record that does not implement `HasIndexingConsent` is listed, since nobody
withdrew it; without phil/indexing-consent installed, no record can withdraw. A page added with `$event->urls->add()`
or `$urls->add()` is not checked: pass the record. Leaving the page out of the sitemap does not keep a search engine
from finding it by a link: the page also sends `noindex`, which `Indexing::robots()` gives for its `X-Robots-Tag` header
or its `<meta name="robots">`.
