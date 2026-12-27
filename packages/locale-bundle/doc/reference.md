# Reference

Every public type of the package, with its role. The namespace is `Phil\LocaleBundle`.

## Application

| Type | Role |
|---|---|
| `PhilLocaleBundle` | The bundle: its configuration `phil_locale` and its services. |
| `Application\SiteLocales` | The locales the site serves, and the closest one to a language tag. |
| `Application\ServedLocale` | One of them: its formats, its host, its name. |
| `Application\LanguageRange` | A language tag, its likely script and its parents in CLDR. |
| `Application\LocaleResolver` | Asks the sources in order. |
| `Application\ResolvedLocale` | The answer: language, formats, source, headers read, whether what was asked is not served. |
| `Application\LocaleFormats` | Chooses the locale of the dates and numbers by region. |
| `Application\LocaleLinks` | The addresses of a page in each language, for a switcher and for the search engines. |
| `Application\LocaleLink` | One of them, for a switcher. |
| `Application\AccountPreference` | The language kept by the account of the request. |
| `Application\ReturnAddress` | Keeps the page a form comes back to within the site. |
| `Application\Contract\LocaleSource` | The port of a source. |
| `Application\Contract\LocalizedRouteParameters` | The port that translates the parameters of an address. |
| `Application\Contract\CurrentAccount` | The port that names the account of the request. |

## Domain

| Type | Role |
|---|---|
| `Domain\Model\AccountLocale` | The language of an account, in `phil_locale_account`. |
| `Domain\Repository\AccountLocaleRepository` | The port that keeps it. |
| `Domain\Event\LocaleChosen` | A visitor chose a language. |

## Infrastructure

| Type | Role |
|---|---|
| `Infrastructure\Source\RouteSource` | The source `route`. |
| `Infrastructure\Source\HostSource` | The source `host`. |
| `Infrastructure\Source\UiLocalesSource` | The source `ui_locales`. |
| `Infrastructure\Source\ChoiceSource` | The source `choice`. |
| `Infrastructure\Source\AccountSource` | The source `account`. |
| `Infrastructure\Source\AcceptLanguageSource` | The source `accept_language`. |
| `Infrastructure\Http\LocaleListener` | Gives each request its language, and `Vary` to its response. |
| `Infrastructure\Http\ChooseLocaleController` | The route `phil_locale_choose`. |
| `Infrastructure\Http\ChoiceCookie` | The cookie of a choice. |
| `Infrastructure\Http\SameOriginGuard` | Refuses a choice posted from another site. |
| `Infrastructure\Doctrine\DoctrineAccountLocaleRepository` | The accounts' languages with Doctrine. |
| `Infrastructure\Doctrine\BinaryKeysListener` | Compares the identifiers byte by byte on MySQL and MariaDB. |
| `Infrastructure\Security\TokenCurrentAccount` | The account of the Symfony user signed in. |
| `Infrastructure\Privacy\LocalePrivacy` | The module `locale` of `phil/privacy-bundle`. |
| `Infrastructure\Twig\LocaleExtension` | The Twig functions below. |
| `Infrastructure\DependencyInjection\EnabledLocalesPass` | Compares the locales with `framework.enabled_locales`. |

## Twig functions

| Function | Gives |
|---|---|
| `phil_language_tag()` | The tag of the page's language, `fr-CA`, for `lang`. |
| `phil_formatting_locale()` | The locale of the dates and numbers, `fr_CA`. |
| `phil_locale_links()` | The page in each language, a list of `LocaleLink`. |
| `phil_locale_switcher(remember = false)` | The switcher; nothing when the page has one language. |
| `phil_locale_offer()` | The choice of a language, for a visitor whose own is not served; nothing for the others. |
| `phil_locale_alternates(query = [])` | The `<link rel="alternate" hreflang>` of the page, with the parameters named. |
