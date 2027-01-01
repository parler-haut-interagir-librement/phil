# phil/directory-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/directory-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/directory-bundle)

**A directory of listings, such as podcasts or shops, that members write and administrators publish.**

phil/directory-bundle keeps listings sorted into genres, such as podcasts, local shops or larp sites, in a single
table. Adding a genre takes a line of configuration and no class. Each listing is a content of phil/content-bundle,
so every change is a version and the history is kept, page by page. Besides content-bundle's title, description,
slug, body and SEO, a listing carries a contact card, an address, a map location, the listings it names and who
edited each version. The bundle gives each genre its routes, forms and pages, and a section of the sitemap. Its author
decides who finds a listing, as phil/indexing-consent names it: everyone, the visitors of the site but not search
engines, or only those who have its address.

It is for a community site where people list what they know. Anyone signed in writes a listing and becomes its
author. The author, the editors the author names and the administrators change it, and an administrator publishes
it, unless `publish_every_change` publishes every change at once. Genres relate as the configuration says (a larp is
played at larp sites), and a listing shows both the listings it names and those that name it. For pages that only
editors write, phil/content-bundle alone is enough.

It is a Symfony bundle built on phil/content-bundle, with Doctrine, Symfony Form and a Symfony Security voter for the
`phil_directory.edit`, `phil_directory.editors` and `phil_directory.publish` attributes. It adds its own capabilities
to content-bundle's pipeline, and takes contact cards, addresses and coordinates from phil/contact-bundle,
phil/address-bundle and phil/geo-bundle.

## Status

| Part | State |
|---|---|
| `Listing` and `ListingDimension`: one table, genres, versions | Implemented and tested |
| The capabilities contact, address, location, related, what the genre adds and edited-by | Implemented and tested |
| `Directory`: create, edit, publish, editors, history | Implemented and tested |
| Relations between genres, declared in the configuration, shown on both listings | Implemented and tested |
| The forms, the controller, the routes of each genre | Implemented and tested |
| The voter `phil_directory.edit`, `.editors`, `.publish` | Implemented and tested |
| The sitemap: one section per genre | Implemented and tested |
| The export and the erasure of `phil/privacy-bundle`, when installed | Implemented and tested |
| Fields, categories and opening hours by genre, each with its own optional bundle | Implemented and tested |
| Contact cards, public or reserved, and prices by genre | Implemented and tested |
| Listings published and withdrawn at a set moment, with `phil/scheduled-transitions-bundle` | Implemented and tested |
| The address and the contact card on the page, by genre | Implemented and tested |
| Closed listings, since a day when it is known | Implemented and tested |
| Drafts refused with a reason, listings confirmed as up to date | Implemented and tested |
| Listings reported, hidden and restored, with `phil/moderation-bundle` | Implemented and tested |
| Claims on a listing, decided by an administrator | Implemented and tested |
| Listings by distance, from the visitor's position in the browser or from a city | Implemented and tested |
| `ListingImporter`: listings created in a batch, with their addresses and dates | Implemented and tested |
| Who finds a listing: listed, kept out of search engines, unlisted (phil/indexing-consent) | Implemented and tested |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing, registering, the security the bundle reads. |
| [Configuration](doc/configuration.md) | Genres and what each adds, the administrator role, publishing, the words of the addresses. |
| [Listings](doc/listings.md) | Writing, editing, editors, publishing, history, who may do what, who finds a listing, closed listings, and erasing a user. |
| [Answers, reports and claims](doc/claims-and-reports.md) | Refusing a draft, confirming, reporting and claiming a listing. |
| [Listings by distance](doc/nearby.md) | Sorting a genre by distance without sending the visitor's position. |
| [Importing listings](doc/import.md) | Moving an application's own tables into the directory, with their addresses and dates. |
| [Routes and pages](doc/routes.md) | The routes of each genre, the templates, the translations, the sitemap. |
| [Extension points](doc/extension-points.md) | What an application implements, configures, replaces or relies on. |
| [Testing](doc/testing.md) | How the bundle is tested, and how to run its tests. |
| [Reference](doc/reference.md) | Every type of the bundle. |

## Quick start

```sh
composer require phil/directory-bundle
```

```php
// config/bundles.php
return [
    // ...
    Phil\DirectoryBundle\PhilDirectoryBundle::class => ['all' => true],
];
```

```yaml
# config/packages/phil_directory.yaml
phil_directory:
    genres:
        podcast: { path: podcasts, title: Podcasts }
```

```yaml
# config/routes/phil_directory.yaml
phil_directory:
    resource: .
    type: phil_directory
```

## Requirements

PHP 8.5 or later; `phil/content-bundle`, `phil/contact-bundle`, `phil/address-bundle`, `phil/geo-bundle` and
`phil/ddd-bundle` 0.1; `phil/indexing-consent` 0.1; Doctrine ORM 3.7; Symfony 8.2.2 (form, routing, security-core); Twig
3.32.1. A genre with fields, categories or opening hours needs `phil/custom-fields-bundle` 0.2, `phil/taxonomy-bundle`
0.2.2 or `phil/opening-hours-bundle` 0.2.2, and one with prices `phil/money-bundle` 0.2.3. `phil/sitemap` lists the
pages when `phil/sitemap-bundle` is installed.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
