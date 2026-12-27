# Configuration

```yaml
# config/packages/phil_locale.yaml
phil_locale:
    default: fr
    locales:
        fr:
            formats: [fr_CA, fr_FR, fr_BE]
            fallbacks: [en]
        en:
            formats: [en_CA, en_US, en_GB]
        pt_PT:
            accepts: [pt]
            name: Português
    sources: [route, choice, account, accept_language]
    set_php_locale: true
    account_table: true
    entity_manager: ~
    x_default:
        home: start
    cookie:
        name: phil_locale
        lifetime_days: 365
        domain: ~
```

| Option | Default | What it does |
|---|---|---|
| `default` | the first locale | The locale of a visitor who asked for none the site serves. |
| `locales` | required | The locales the site is translated into, `fr` or `fr_CA`; a plain list when they need no option. |
| `locales.*.formats` | the locale itself | The locales its dates and numbers may be written in, the usual one first, all of its language. |
| `locales.*.fallbacks` | `null` | The served locales read in turn when a content is missing; `null` for the parents CLDR gives. |
| `locales.*.accepts` | `[]` | Other language tags it answers. |
| `locales.*.host` | `null` | The host that serves it. Either every locale has one, or none has. It may come from an environment variable. |
| `locales.*.name` | the language, in itself | Its name in the switcher. |
| `sources` | the six below, in that order | Where to read the language. |
| `set_php_locale` | `true` | Whether PHP's default locale becomes the one of the dates and numbers. |
| `account_table` | `true` | Whether the accounts' languages live in the bundle's table. |
| `entity_manager` | `null` | The Doctrine entity manager of that table; the default one when `null`. |
| `x_default` | `{}` | The route of an address without a language, by the route of the page that has one. |
| `cookie.name` | `phil_locale` | The cookie that keeps a choice. |
| `cookie.lifetime_days` | `365` | How long it is kept, 400 days at most, as browsers do. |
| `cookie.domain` | `null` | The domain that shares the choice with its subdomains; the host alone when `null`. |

## The sources

| Name | What it reads |
|---|---|
| `route` | The `_locale` of the route. |
| `host` | The host, against `locales.*.host`. |
| `ui_locales` | The parameter of the address an OpenID Connect client sends to a sign-in page: tags separated by spaces. |
| `choice` | The cookie the switcher wrote. |
| `account` | The language kept by the account signed in. |
| `accept_language` | The languages the browser asks for. |

A source left out is never read. Another entry is the id of a service of yours, as
[Extension points](extension-points.md) shows. When two files set `sources`, the last one replaces the other; so it is for
`formats`.

## The address without a language

A site whose pages are at `/fr` and `/en` often has a page at `/` too, in the language of the visitor. `x_default: { home:
start }` says that the route `start` is the address without a language of the route `home`:

- search engines get it as `x-default`, the version for the languages the site does not have;
- on that page, the switcher links to `/fr` and `/en`, which makes it the page to choose a language on.

Each is a route of its own, for one page. The two take the same parameters.

## The fallbacks

`fallbacks` does not change the language of a page: it tells a package that reads translated content what to show when a
text is missing. They are available as the service `Phil\LocaleDimensions\DeclaredLocales`. The translator of Symfony
keeps its own list, `framework.translator.fallbacks`.
