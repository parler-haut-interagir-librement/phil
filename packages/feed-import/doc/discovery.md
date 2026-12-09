# Discovery

A person rarely knows the address of a feed: they give the address of a site. `Discovery\FeedLocator::locate()` reads
that address and lists the feeds behind it, for them to choose from.

```php
$feeds = FeedLocator::create()->locate('https://news.example.org/');

foreach ($feeds as $feed) {
    // $feed->url, $feed->title, $feed->format
}
```

- When the address answers with an HTML or XHTML page, the feeds it announces are listed, by
  `Discovery\FeedDiscovery::in()`.
- When it answers with a feed the reader accepts, that feed is the only one listed, at the address that answered after
  its redirects, with its title and its format.
- Otherwise, none is listed.

The address is read through `phil/safe-http`, as every feed is: `create()` gives 10 seconds to connect and wait, 20
for the whole read, the reader's bytes and 3 redirects. An address that is not a public web address throws
`Exception\InvalidSource`; an answer that cannot be read, `Exception\SourceUnavailable`, its message showing the
address by its origin alone.

## The feeds a page announces

`FeedDiscovery::in(string $html, Url $page)` parses the page, never runs it, and lists its
`<link rel="alternate">` elements of type `application/rss+xml`, `application/atom+xml` or `application/rdf+xml`,
wherever they are in the page, in its order:

- each address resolves against the page's `<base href>`, then the page's own address, and is kept only when it is a
  public web address;
- each address is listed once, `MAX_FEEDS` (20) at most;
- the title is the link's `title` on one line, cut to `TITLE_CHARS` (200) characters, or null;
- the format is the one the media type declares.

A `rel` that holds `alternate` among other values counts; a `rel="feed"` alone, or a link of another type, does not.
