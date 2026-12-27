# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Read the language elsewhere | Implement `LocaleSource` and name the service in `phil_locale.sources` |
| Translate a slug in the addresses of the switcher | Implement `LocalizedRouteParameters` |
| Keep the language on the application's own user entity | Set `account_table: false`, implement `AccountLocaleRepository` and alias it to your service |
| Name the account otherwise than by the Symfony user's identifier | Implement `CurrentAccount` and alias it to your service |
| Act when a visitor chooses a language | Listen to `LocaleChosen`: the locale, and the account or `null`; an exception is logged, and the choice stands |
| Change the markup | Override `@PhilLocale/switcher.html.twig` or `@PhilLocale/offer.html.twig`, or write it from `phil_locale_links()` |

## Translated slugs

The switcher changes the `_locale` of the current route and keeps its other parameters. When a parameter is translated
too, say how. Every service that implements the port is asked, without a tag to add when services are autoconfigured:

```php
use Phil\LocaleBundle\Application\Contract\LocalizedRouteParameters;
use Phil\LocaleDimensions\Locale;

final readonly class ArticleSlugs implements LocalizedRouteParameters
{
    public function __construct(
        private ArticleRepository $articles,
    ) {
    }

    public function translate(string $route, array $parameters, Locale $locale): ?array
    {
        if ('article_show' !== $route) {
            return $parameters;
        }

        $slug = $this->articles->slugIn($parameters['slug'], $locale->value);

        return null === $slug ? null : ['slug' => $slug] + $parameters;
    }
}
```

`null` says that the page does not exist in the language: the switcher leaves it out.

## A source

A source reports the languages it was asked for, as they were written; the bundle finds the closest one the site serves.

```php
use Phil\LocaleBundle\Application\Contract\LocaleSource;
use Symfony\Component\HttpFoundation\Request;

final readonly class KioskSource implements LocaleSource
{
    public function name(): string
    {
        return 'kiosk';
    }

    public function requested(Request $request): array
    {
        $language = $request->headers->get('X-Kiosk-Language');

        return null === $language ? [] : [$language];
    }

    public function vary(): array
    {
        return ['X-Kiosk-Language'];
    }

    public function needsAuthentication(): bool
    {
        return false;
    }
}
```

A source that reads the user returns `true` from `needsAuthentication()`: it is asked once the firewall has run.
