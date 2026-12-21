# Links, redirects and canonical addresses

## The field `LinkType`

`LinkType` sets a link as an editor means it, to and from a `Link`: its kind, its value, and the attributes of the tag.

```php
use Phil\UrlBundle\Infrastructure\Form\LinkType;

$builder->add('link', LinkType::class, [
    'kinds' => ['url', 'page'], // every kind by default, in the order of declaration
    'download' => true,         // a checkbox to make the link a download
    'anchor' => true,           // the part after #, letters, digits, - and _
    'rel' => ['sponsored'],     // added to every link of the field: nofollow, sponsored, ugc, external, me
]);
```

| Kind | Value | `href` |
|---|---|---|
| `url` | A web address, `https://` added when the scheme is missing | `https://example.com/guide` |
| `email` | An e-mail address | `mailto:ada@example.com`, `?`, `#`, `%` and `&` escaped |
| `phone` | Digits, a leading `+`, spaces, dots, hyphens, parentheses; 3 to 15 digits | `tel:+15145550123` |
| `sms` | The same | `sms:+15145550123` |
| the application's | A page of its content, a file of its media library | what its `LinkKind` makes of it |

The field offers the text shown, a new window, a title and a name for screen readers. A value that is none of its kind
— `javascript:alert(1)` as a phone number — makes the field invalid; an empty value is no link. With
`phil_url.link.strip_tracking`, the web addresses lose their tracking parameters.

An application adds a kind by a service implementing `LinkKind`, autoconfigured with the tag `phil_url.link_kind`:

```php
use Phil\UrlBundle\Application\Link\LinkKind;

final readonly class PageLink implements LinkKind
{
    public function name(): string { return 'page'; }
    public function label(): string { return 'link.page'; }
    public function href(string $value): ?string { return $this->pages->path($value); }
    public function text(string $value): string { return $this->pages->title($value); }
}
```

## The tag

`link_tag(link)` writes the whole `<a>` tag, every attribute escaped. A new window adds `target="_blank"` and
`rel="noopener noreferrer"`, so that the page opened can neither reach this one by `window.opener` nor learn its
address; a download adds `download`.

```twig
{{ link_tag(event.link) }}
{# <a href="https://example.com/guide.pdf#p2" target="_blank" rel="noopener noreferrer" title="The guide" download>Guide</a> #}
```

A web address of an international kind of `phil/url` carries it in `data-url-type`, the value of its `KnownUrlType`;
a website, an e-mail address or a phone number carries none. The optional `social.css` of `phil/ux-css` paints the
icon of such a link in the colour of the brand, without a class nor a `style` attribute; the text of the link keeps
its colour, and names the platform.

```twig
{{ link_tag(member.youtube) }}
{# <a href="https://www.youtube.com/@phil" data-url-type="youtube">YouTube</a> #}
```

## Redirects after a form

The service `Phil\Url\TrustedRedirects` follows a target only to the page's own origin or to the origins of
`phil_url.trusted_origins`; anything else gets the fallback:

```php
public function login(Request $request, TrustedRedirects $redirects): Response
{
    // ...
    $page = Url::fromString($request->getUri());
    $target = $redirects->targetOr($request->query->getString('next') ?: null, $page, Url::fromString($this->generateUrl('home', [], UrlGeneratorInterface::ABSOLUTE_URL)));

    return $this->redirect($target->toString());
}
```

See [Redirects, tracking, campaigns and public suffixes](https://github.com/parler-haut-interagir-librement/url/blob/main/doc/links-and-redirects.md)
in `phil/url` for what is refused.

## The canonical address on the domain of its language

A site with a domain per language declares them in `phil_url.locale_origins`. `canonical_url(page, locale)` writes the
page's canonical address on the domain of that language, its tracking parameters and fragment dropped, whatever domain
the page was served from:

```twig
<link rel="canonical" href="{{ canonical_url(app.request.pathInfo, app.request.locale) }}">
<link rel="alternate" hreflang="en" href="{{ canonical_url(sheet.englishPath, 'en') }}">
<link rel="alternate" hreflang="fr" href="{{ canonical_url(sheet.frenchPath, 'fr') }}">
```

A regional locale, `fr_CA`, takes its language's domain when it has none of its own. A language without a domain gives
an empty text. The service `LocaleOrigins` gives the same in PHP.

## Campaign links

`campaign_url` tags the site's own links for its statistics:

```twig
{{ url('membership')|campaign_url('newsletter', 'email', 'fall-2026') }}
```

## Public suffixes

With `phil_url.public_suffix_list`, the service `Phil\Url\PublicSuffixList` reads the list the application keeps up to
date, for `registrableDomain()` and `sameSite()`.
