# Lifetime and variants

A page is rendered from fragments: its own template, the blocks it includes, the controllers it renders inline. Each
may know something the page must honour in a shared cache: that it is fresh for a minute only, that its content changes
at a set moment, that it depends on a request header. The bundle gathers what the fragments say while the page is
rendered, like its tags, and writes it into the main response when it leaves.

| From | Lifetime | Next change | Request headers |
|---|---|---|---|
| A template | `{{ cache_max_age(60) }}` | `{{ cache_changes_at(page.unpublishAt) }}`, nothing for `null` | `{{ cache_vary('Accept-Language') }}` |
| Code | `ResponseTags::maxAge(60)` | `ResponseTags::changesAt($moment)` | `ResponseTags::varyBy('Accept-Language')` |
| A fragment rendered inline | Its `s-maxage`, `max-age` or `Expires` | — | Its `Vary` |

## The shortest lifetime

The main response keeps the shortest lifetime of its fragments and of the time left until the next change of its
content, counted from its `Date`. A moment already past when the response leaves has happened, and shortens nothing.
Browsers and shared caches are counted apart: the bundle brings the `max-age` the response declares down to the
shortest lifetime in a browser, its `s-maxage` to the shortest in a shared cache. It only lowers. A public response
with a `max-age` alone, which a shared cache reads too, takes the shorter of the two; so does a response fresh by its
`Expires` only, which gets a `max-age` that takes precedence over it. A response that declares no
lifetime is not cached, and stays so: the application still says whether a page is cached, and for how long at most.

```twig
{# A page cached ten minutes, with a block of offers that change every minute and a page withdrawn at a set time #}
{{ cache_max_age(60) }}
{{ cache_changes_at(page.unpublishAt) }}
```

A fragment rendered inline with `render(controller(…))` gives its own `Cache-Control`:

| The fragment | The page |
|---|---|
| `max-age`, `s-maxage` or `Expires` | Brought down to them, less the `Age` of the fragment |
| `private` | `private`, without `s-maxage`; a `max-age` is lowered as above |
| `no-cache` | Its lifetimes fall to 0: asked again each time |
| `no-store` | `no-store, private` |
| Nothing said, or `public` alone | Left as it is |

A fragment marked `no-store` makes the whole page `no-store, private`. Symfony's own default, `no-cache, private`, says
nothing: write `no-store` when a fragment must never be kept. Symfony also marks a response `private` when it sets a
`max-age` without `public`: give a shared fragment `public` or an `s-maxage`. A fragment the cache in front includes by
ESI is a request of its own, which that cache keeps on its own terms.

## The headers a page varies by

`Vary` names the request headers a response depends on: a shared cache keeps one copy per value of each of them. The
headers the fragments name are added to those of the response, each once, whatever their case.

| Header | When a fragment names it | What it costs in a shared cache |
|---|---|---|
| `Accept-Language` | It picks the language from what the browser asks | One copy per value the browsers send, `fr-CA,fr;q=0.9` and `fr` apart; a language in the URL, `/fr/…`, shares far better |
| `Sec-GPC` | It reads Global Privacy Control: a consent banner, a tracker left out | Two copies: with `Sec-GPC: 1` and without |
| `Cookie` | It reads any cookie: a consent, a session, a preference | Nearly one copy per visitor: the page is in practice no longer shared |

A page that shows a consent banner varies by `Cookie` and `Sec-GPC`, as phil/privacy-bundle's consent pages do: such
a page stops being shared once the banner is on it. Keep the banner out of the shared page instead: render it as a
fragment the cache includes by ESI, or ask for it from the browser, so that the page itself varies by neither. For a
cookie that does change what every visitor in a group sees, a currency or a tax display, use the context fingerprint.

## The context fingerprint

A `CacheContext` names something other than the URL that changes a page for everyone who shares it: the currency, the
tax display, a customer group whose prices are public. The bundle folds the values of every context into a
fingerprint, kept in the `phil_cache_context` cookie, which the cache in front adds to its key: one cached page per
combination of contexts, instead of one per visitor that `Vary: Cookie` would make.

```php
final readonly class CurrencyContext implements CacheContext
{
    public function __construct(private RequestStack $requests) {}

    public function name(): string { return 'currency'; }

    public function values(): array { return ['CAD', 'USD']; }   // the default first

    public function current(): string
    {
        return $this->requests->getMainRequest()?->cookies->getString('currency', 'CAD') ?? 'CAD';
    }
}
```

| Case | What the response gets |
|---|---|
| Every context at its default value, no cookie | Nothing: the default visitors share the page without a cookie |
| A context leaves its default, or changes | `Set-Cookie: phil_cache_context=<fingerprint>`, and the response is made `private` |
| Back to the defaults with the cookie still sent | The cookie cleared, and the response is made `private` |
| The cookie sent matches the contexts | Nothing: the page is cached under that fingerprint |
| A context gives a value it did not declare | No cookie, and the response is made `private` |

A response that sets or clears the cookie is made `private`, so that no shared cache keeps a `Set-Cookie` and hands
the cookie, and the context, to the visitors after. A value nobody declared belongs to no variant: cached, it would
make one no one bounded, or show the default visitors another context's page.

The fingerprint is 32 hexadecimal characters, an HMAC of the contexts' values under a key derived from the kernel
secret: it cannot be computed from the values it stands for, so a visitor who changes the cookie lands on no variant
they could not reach by switching contexts. It is no access control: content kept from some visitors is not cached in
a shared cache at all.

Each context's values bound the variants of a page: their product may not exceed `context.max_variants`, 32 by
default, or the first response throws a `LogicException`, so that the bound shows in development.

```yaml
phil_http_cache_tags:
    context:
        cookie: phil_cache_context   # letters, digits, "_" and "-", at most 64
        max_variants: 32             # 1 to 1024
```

Varnish adds the cookie to the hash. Its built-in `vcl_recv` passes every request that carries a cookie, so the
application's VCL looks a cached page up itself, leaving the cookies for the application, which reads its contexts
from them on a miss. A `private` response, or one that sets a cookie, is still not kept, and Symfony makes a response
`private` once it uses the session:

```vcl
import cookie;

sub vcl_recv {
    if (req.http.Authorization || (req.method != "GET" && req.method != "HEAD")) {
        return (pass);
    }
    cookie.parse(req.http.Cookie);
    set req.http.X-Cache-Context = cookie.get("phil_cache_context");
    return (hash);
}

sub vcl_hash {
    hash_data(req.http.X-Cache-Context);
}
```

A CDN keys on a cookie by its own settings, when its plan allows it: Cloudflare by a cache rule's custom key, Fastly by
VCL as above.
