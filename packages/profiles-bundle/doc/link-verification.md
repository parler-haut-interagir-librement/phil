# Link verification

A link is verified when the page it leads to links back to the profile's page by a `rel="me"` link, as Mastodon
verifies the links of a profile. The application then marks the link `rel="me"` on its page, and `personJsonLd()`
lists it in `sameAs` when it is public.

```yaml
phil_profiles:
    link_verification: { enabled: true }
```

```php
use Phil\ProfilesBundle\Application\LinkVerifier;
use Phil\Url\Url;

$verified = $verifier->verify('member-17', Url::fromString('https://example.org/members/member-17'));
```

`verify()` checks each link of the profile, then marks verified the links whose page links back, at the moment of the
clock, and takes the mark off the others. It returns the links verified. Each page is fetched: run it in a message
handler of the application, never during a request — a message that carries the member's identifier, the handler
building the address of the profile's page.

The marks are written on the profile as it is stored once every page is checked, through
`ProfileRepositoryInterface::markVerified()`, in one atomic step: a link the member removed meanwhile is not brought
back, and a profile erased meanwhile stays erased. The Doctrine repository reads the row again under a write lock, in
the transaction that writes the marks; a repository of the application gives the same guarantee its own way.

## What is read

The bundle's `HttpLinkChecker` fetches each page with Symfony's HTTP client:

- the client wrapped in `NoPrivateNetworkHttpClient`, so that neither a link nor a redirection reaches a private or
  local address;
- a `GET` asking for HTML, three redirections at most, five seconds to answer and ten in all;
- a page that answers 200 with `text/html` or `application/xhtml+xml`, read up to 512 KiB; any other answer, or a
  failure, does not link back;
- a page whose tree would take too much memory or time, as `HtmlGuard` of `phil/safe-http` tells before parsing it, does
  not link back either;
- a page served, after the redirections, from another origin than the link's — another host, port or scheme — does not
  link back either: its links prove nothing of the address the member gave. Only an upgrade from `http` to `https` on
  the same host is followed.

The HTML is parsed by the DOM extension of PHP as a browser parses it. The `<a>` and `<link>` elements whose `rel`
holds the token `me`, without case, give their `href`, resolved against the address the page was served from, after the redirections; an address that is not a
web address on a public host is skipped, and 500 links at most are kept. The target is compared with `phil/url`, on the
canonical form of both addresses.

## Another checker

An application that checks the links another way — through a proxy, from a cache — implements
`LinkCheckerInterface::linksBack()` and names its service in `link_verification.checker`.
