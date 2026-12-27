# Installation

```sh
composer require phil/activitypub-bundle
```

With Symfony Flex, the recipe of the package registers the bundle, and writes `config/packages/phil_activitypub.yaml`
and `config/routes/phil_activitypub.yaml`. Without Flex, register the bundle and that of the kit, in
`config/bundles.php`:

```php
Phil\ActivitypubBundle\PhilActivitypubBundle::class => ['all' => true],
Phil\UxKitBundle\PhilUxKitBundle::class => ['all' => true],
```

Import its routes without a prefix, since WebFinger lives under `/.well-known`:

```yaml
# config/routes/phil_activitypub.yaml
phil_activitypub:
    resource: '@PhilActivitypubBundle/config/routes.php'
```

| Route | Path | What it serves |
|---|---|---|
| `phil_activitypub_webfinger` | `GET /.well-known/webfinger` | The WebFinger answer of an actor of the site. |
| `phil_activitypub_actor` | `GET /actors/{username}` | The document of an actor. |
| `phil_activitypub_inbox` | `POST /actors/{username}/inbox` | The inbox of an actor. |
| `phil_activitypub_outbox` | `GET /actors/{username}/outbox` | The public texts of an actor, by pages. |
| `phil_activitypub_followers` | `GET /actors/{username}/followers` | How many follow an actor, never who. |
| `phil_activitypub_object` | `GET /actors/{username}/objects/{key}` | A public text, or `410` once it is deleted. |
| `phil_activitypub_shared_inbox` | `POST /inbox` | The shared inbox of the site. |

Last, write the `LocalActors` service that returns the actors of the site, and name it in the configuration: see
[Extension points](extension-points.md). The ids of its actors are the addresses of `phil_activitypub_actor`.

## The tables

With `store: doctrine`, the bundle adds its tables, whose names start with `phil_activitypub_`, to the schema the ORM
generates: `doctrine:migrations:diff` writes the migration that creates them.

| Table | What it keeps |
|---|---|
| `phil_activitypub_followers` | The followers of the actors of the site. |
| `phil_activitypub_follow_requests` | The follows an actor has not answered yet. |
| `phil_activitypub_following` | The actors of other servers that those of the site follow. |
| `phil_activitypub_objects` | The texts published, and the addresses of the deleted ones. |
| `phil_activitypub_keys` | The keys of the actors, the private ones sealed. |
| `phil_activitypub_server_failures` | The servers that no longer answer. |
| `phil_activitypub_signature_versions` | The generation of HTTP signatures each server accepted last. |
| `phil_activitypub_seen_signatures` | The hash of the signatures received, for as long as their date holds. |

## The host of the site

The signatures name the host they were made for, and the bundle reads it from the request. List the hosts of the site in
`framework.trusted_hosts`: a server that answers for any host would accept a request signed for another site.

```yaml
# config/packages/framework.yaml
framework:
    trusted_hosts: ['^example\.com$']
```

A proxy in front of the application passes the `Host` as it came. It may end TLS: the addresses are rebuilt in https
whatever it says.

## The worker

With `delivery: messenger`, a worker sends the activities:

```sh
bin/console messenger:consume activitypub
```

## The share page

With `share.enabled`, import its route too; a prefix may be added:

```yaml
# config/routes/phil_activitypub_share.yaml
phil_activitypub_share:
    resource: '@PhilActivitypubBundle/config/share_routes.php'
```

The page and its button need `symfony/twig-bundle`, `symfony/translation` and `symfony/ux-twig-component`; without one of
them, the container does not build. `symfony/asset` gives the page the stylesheet of the kit and that
of the bundle, `share.css`, which `bin/console assets:install` publishes; nothing is styled inline, so a strict content
security policy holds:

```sh
composer require symfony/asset symfony/twig-bundle symfony/translation symfony/ux-twig-component
```

They are drawn with the recipes `Alert`, `Button`, `Field`, `Input` and `SkipLink` of the PHIL UX kit, which the Symfony
UX Toolkit copies into the application:

```sh
for recipe in alert button field input skip-link; do
    php bin/console ux:install $recipe --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
done
```

They are found under the components subdirectory of the `ux_toolkit` configuration; where the Toolkit is not enabled, as
in production often, repeat it in `phil_ux_kit.components.subdirectory`. The kit logs the recipes that are missing.

## Requirements

The package needs PHP 8.5 or later, with the `mbstring`, `openssl`, `sodium` and `uri` extensions, Symfony 8.2 or
later and Doctrine ORM 3.8 or later. The inbox reads the clock through `Psr\Clock\ClockInterface` and dispatches
through the `event_dispatcher` service, both given by FrameworkBundle.
