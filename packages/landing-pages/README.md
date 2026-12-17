# phil/landing-pages

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/landing-pages/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/landing-pages)

**Landing pages for a campaign or a launch, composed from ready-made sections in the site's theme.**

phil/landing-pages is a plain PHP library.

The administration composes a page from ready-made sections — a hero, testimonials, benefits, a call to action,
frequently asked questions and a form of the site — in the order it chooses. There is no free layout: the sections
take the site's theme, its mobile view and its accessibility, and the page weighs no more than an ordinary content
page, without a script of its own.

A page has an address, a title and a description; it may be published at a set moment and expire at another, sending
its visitors on or answering that it is gone. A page sent only by mail stays out of search engines. A page is kept and
exchanged as JSON, read within limits that refuse anything else, and written as plain HTML for the site's layout.

## Status

| Part | State |
|---|---|
| The sections: hero, proof, benefits, call to action, questions and form | Implemented |
| `LandingPage`: address, title, description, sections in any order, schedule, noindex, address after expiry, campaign | Implemented |
| `Schedule`: publication and expiry | Implemented |
| `LandingPageJson`: reading and writing a page as JSON within the `Limits` | Implemented |
| `LandingPageResolver`: shown, not found, gone or sent on, from the schedule; preview for the administration | Implemented |
| `LandingPageRenderer`: plain HTML with the theme's classes, the head and the `X-Robots-Tag` header | Implemented |
| A locked structure that a template imposes, from `phil/content-templates` | Planned |
| The sections as blocks of `phil/page-builder`, and expiry through `phil/content-expiry` | Planned |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements and installing. |
| [Usage](doc/usage.md) | The sections, the page, the schedule, the JSON format, the limits, the resolver and the renderer. |
| [Extension points](doc/extension-points.md) | What an application may replace or add, and when it is stable. |
| [Testing](doc/testing.md) | The package's tests and fuzz target. |
| [Reference](doc/reference.md) | Every public type, with its role. |

## Quick start

```sh
composer require phil/landing-pages
```

```php
use Phil\LandingPages\{LandingPageJson, LandingPageResolver};
use Phil\LandingPages\Rendering\LandingPageRenderer;

// When the administration saves a page:
$store->save(new LandingPageJson()->decode($request->getContent()));

// When a visitor opens /p/{slug}:
$resolution = new LandingPageResolver($store, $clock)->resolve($slug);

if (null !== $resolution->page) {
    $rendered = new LandingPageRenderer($forms)->render($resolution->page);
    // Put $rendered->body in the content block of the layout, $rendered->head in its head, and send $rendered->headers.
}
```

## Requirements

PHP 8.5 or later, and a PSR-20 clock such as `symfony/clock`.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
