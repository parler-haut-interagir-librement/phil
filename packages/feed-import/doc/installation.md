# Installation

```sh
composer require phil/feed-import
```

The package needs PHP 8.5 or later, with the `dom`, `filter`, `libxml` and `mbstring` extensions, and its URI extension,
which PHP 8.5 always has. It requires:

- `phil/safe-http`, which reads the feeds and the pages: no private network, every redirect checked, time and bytes
  bounded;
- `phil/markup`, whose `HtmlPurifier` makes the HTML of the entries safe to show;
- `phil/url`, which checks every address;
- `psr/clock`, for the clock the importer reads, and `symfony/http-client-contracts`, for the client a fetcher may be
  given.

`HttpFeedFetcher::create()` and `FeedLocator::create()` build their own client with `symfony/http-client` when none is
given: require it in the application, as a Symfony application already does.
