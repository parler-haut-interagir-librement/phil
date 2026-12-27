# phil/locale-bundle

**The language of each request: ordered sources, the closest served locale by CLDR, and a switcher that keeps the page.**

phil/locale-bundle is a Symfony bundle.

A site in several languages has to decide, for each request, which one to answer in. The address may say it, or the host,
the `ui_locales` of a sign-in, a choice made earlier, the account, the browser. The bundle asks these sources in an order
you write in the configuration, and keeps the first that names a language the site serves.

What was asked rarely matches word for word. The bundle follows the parent locales of CLDR: `fr-BE` is answered in `fr`,
`es-MX` in `es`, and `zh-TW`, which is written in traditional characters, never in `zh`. A regional variant never stands
for another one unless you say so: `pt-BR` is not answered in `pt_PT` by accident.

The language of the texts is not the locale of the dates. A site translated once into French may write its dates and
prices as Canada, France or Belgium does, by the region of the visitor.

The switcher leads to the same page in the other language, with its query, on the host of that language when each has its
own. It never guesses from an IP address, and never redirects on its own: a visitor who asked for a language the site does
not have is offered the ones it has.

## Status

| Part | State |
|---|---|
| Sources in the order of the configuration: route, host, `ui_locales`, choice, account, browser | Done |
| The closest served locale, by the parent locales and the scripts of CLDR | Done |
| The locale of the dates and numbers, apart from the language | Done |
| The switcher and the addresses of the page in each language | Done |
| The offer of a language to a visitor whose own is not served | Done |
| The `hreflang` of the versions of a page, `x-default` included | Done |
| The choice, kept in a cookie and on the account | Done |
| Access and erasure requests, through `phil/privacy-bundle` | Done |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, table and route. |
| [Configuration](doc/configuration.md) | Every option, with an example. |
| [Usage](doc/usage.md) | How a language is found, the dates and numbers, the switcher, the caches, what is kept of a visitor. |
| [Extension points](doc/extension-points.md) | The ports to implement, the event, and when they are stable. |
| [Testing](doc/testing.md) | How the bundle is tested, and how to test an application. |
| [Reference](doc/reference.md) | Every class and service of the bundle. |

## Quick start

```yaml
# config/packages/phil_locale.yaml
phil_locale:
    locales:
        fr: { formats: [fr_CA, fr_FR] }
        en: { formats: [en_CA, en_US] }
```

```twig
<html lang="{{ phil_language_tag() }}">
    <head>
        {{ phil_locale_alternates() }}
    </head>
    <body>
        {{ phil_locale_offer() }}
        {{ phil_locale_switcher() }}
    </body>
</html>
```

## Requirements

PHP 8.5 or later with `ext-intl` and `ext-mbstring`, and Symfony 8.2.2 or later. The switcher is drawn with three recipes
of `phil/ux-kit-bundle`. Doctrine ORM, symfony/security-bundle and `phil/privacy-bundle` are optional: each part is wired
when its package is installed.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
