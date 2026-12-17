# phil/share-links-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/share-links-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/share-links-bundle)

**Wires phil/share-links into Symfony: its stores in Doctrine DBAL, the routes a link opens with its password form and
the headers of a shared page, the page that manages the links of a resource, and the alert of a link as an event.**

phil/share-links-bundle is a Symfony bundle. It registers `ShareLinks` of `phil/share-links` and keeps the links, their
visits, the salt of the day and the subscriptions of the readers in four tables. With `pages`, it serves the address of
a link, `/s/{token}` or `/s/{prefix}.{token}`, and the resources below it when the link covers them: it checks the
token, the expiry, the password, the policy and the scope, then hands the page to the application's `SharedPages`. A
protected link asks for its password, through a form with a CSRF token, at most five times in 15 minutes from one
address, and keeps it in a sealed cookie for the session of the browser. Every page of the bundle's routes is sent
`noindex`, `no-referrer` and `no-store`. With `management`, the owner of a resource lists its links with their visits,
creates one, and revokes one. Past its alert threshold, a link dispatches `ShareLinkThresholdReached`, for the
application to tell its owner. With `subscriptions`, a reader of a shared page gives an email address, confirms it from
the email it receives (double opt-in), then gets an email at each change the application announces, with a one-click
unsubscription.

## Status

| Part | State |
|---|---|
| `PhilShareLinksBundle` and its configuration `phil_share_links` | Implemented and tested |
| `ShareLinks`, its stores in Doctrine DBAL or in memory, and the schema listener | Implemented and tested |
| The routes a link opens, the password form and its rate limiter, the headers of a shared page | Implemented and tested |
| The management page: the links of a resource, their visits, creating and revoking | Implemented and tested |
| The alert of a link as the event `ShareLinkThresholdReached` | Implemented and tested |
| The anonymous subscription of a reader to the changes of a shared subtree, with a double opt-in | Implemented and tested |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements and installing. |
| [Configuration](doc/configuration.md) | Every option, with an example. |
| [Pages](doc/pages.md) | The routes, the password, the headers, the management page and the templates. |
| [Extension points](doc/extension-points.md) | The services to replace, the event to listen to, and when they are stable. |
| [Testing](doc/testing.md) | The bundle's tests, its fuzz target, and the servers its integration tests read. |
| [Reference](doc/reference.md) | Every class and service of the bundle. |

## Quick start

```php
// config/bundles.php
Phil\ShareLinksBundle\PhilShareLinksBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_share_links.yaml
phil_share_links:
    hierarchy: App\Sharing\DocumentTree
    pages:
        enabled: true
        renderer: App\Sharing\DocumentPages
    management: true
```

```yaml
# config/routes/phil_share_links.yaml
phil_share_links:
    resource: '@PhilShareLinksBundle/config/routes.php'
    prefix: /s
phil_share_links_manage:
    resource: '@PhilShareLinksBundle/config/routes/manage.php'
    prefix: /admin/share-links
```

Then generate the migration of the three tables with `bin/console doctrine:migrations:diff`.

## Requirements

PHP 8.5 or later with the sodium extension, Symfony 8.2 or later, Doctrine DBAL 4.6 and Twig 3.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
