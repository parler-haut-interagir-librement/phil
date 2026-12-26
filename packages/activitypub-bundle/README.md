# phil/activitypub-bundle

[![OpenSSF
Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/activitypub-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/activitypub-bundle)

**Full Fediverse federation: an actor per member (opt-in), group, section or tag, WebFinger, signed outbox,
followers, remote replies, inbound moderation and share button, aiming at Lemmy and Mbin compatibility.**

phil/activitypub-bundle is a Symfony bundle, written from the ActivityPub recommendation of the W3C and from what
Mastodon, Lemmy and Mbin actually accept, with no library or hosted service between the site and the other servers.

**No server of the Fediverse has been tried yet.** The tests go as far as two applications that follow and answer each
other on one machine.

The application says which **actors** the site has — its members who turned federation on (it is off by default), its
groups, sections and tags — through its own `LocalActors` service. Another server finds an actor by **WebFinger**
(`name@host`), reads its **document**, and follows it by posting a `Follow` to its **inbox**. Every request to an inbox
must carry an **HTTP signature** — by RFC 9421, or by the older draft-cavage that part of the Fediverse still sends —
that the bundle checks against the key of the actor, read through `phil/safe-http`; the actor of the activity must be
the one who signed, and a request received twice is refused. The site **blocks** whole
servers, or names the only ones it federates with, before any request to them.

A `Follow` is kept and answered by an `Accept`; an `Undo` of it removes the follower. Every other activity — a reply, a
like, an announce, a report — is handed to the listeners of `ActivityReceived`, which moderate it and keep it, or drop
it. The **outbox** delivers an activity of the site to its followers, once per server that has a shared inbox, each
delivery **signed** with the key of its actor: by RFC 9421 first, then by the older draft when the server refuses it.

## Status

| Part | State |
|---|---|
| `PhilActivitypubBundle` and its configuration `phil_activitypub` | Implemented and tested |
| The vocabulary: addresses, handles, actors, remote actors, activities, keys, read strictly | Implemented, tested and fuzzed |
| WebFinger and the documents of the actors | Implemented and tested |
| HTTP signatures by RFC 9421, with `Content-Digest`, and by draft-cavage: signed and checked, replays refused | Implemented, tested and fuzzed |
| The inbox and the shared inbox: follows, their undoing, the other activities handed to `ActivityReceived` | Implemented and tested |
| The outbox, its signed deliveries, the instance policy | Implemented and tested |
| The followers in memory; the application's own store by its service | Implemented and tested |
| Expired and revoked keys refused, keys published apart, signed reading of other servers | Implemented and tested |
| The storage in Doctrine DBAL, on SQLite, MySQL, MariaDB and PostgreSQL | Implemented and tested |
| The Messenger delivery: spaced retries, dead servers left alone | Implemented and tested |
| Followers approved by hand, actors of other servers found and followed | Implemented and tested |
| `Publisher`, the outbox and followers collections, the replies received, the pages announced | Implemented and tested |
| Groups that announce for Lemmy and Mbin, votes at the site's choice, key rotation | Implemented and tested |
| The share page and its button, drawn with the PHIL UX kit, in English and French | Implemented and tested |
| The Flex recipe: the bundle, its routes and its configuration | Implemented and tested |
| FEP-8b32 proofs, the reading of an object by its address | Planned after 1.0 |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements and installing. |
| [Configuration](doc/configuration.md) | Every option, with an example. |
| [Federation](doc/federation.md) | WebFinger, signatures, the inbox and the outbox, step by step. |
| [Publishing and following](doc/publishing.md) | Texts, replies, follows, groups, votes, keys, pages, the share page. |
| [Threat model](doc/threat-model.md) | What the bundle protects, from whom, and what it leaves to the application. |
| [Extension points](doc/extension-points.md) | The services to replace, the event to listen to, and when they are stable. |
| [Testing](doc/testing.md) | The bundle's tests, on real databases too, and its fuzz targets. |
| [Reference](doc/reference.md) | Every class and service of the bundle. |

## Quick start

```php
// config/bundles.php
Phil\ActivitypubBundle\PhilActivitypubBundle::class => ['all' => true],
Phil\UxKitBundle\PhilUxKitBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_activitypub.yaml
phil_activitypub:
    hosts: [example.com]
    local_actors: App\Federation\Actors
```

```yaml
# config/routes/phil_activitypub.yaml
phil_activitypub:
    resource: '@PhilActivitypubBundle/config/routes.php'
```

## Requirements

PHP 8.5 or later, with the `mbstring`, `openssl`, `sodium` and `uri` extensions, Symfony 8.2 or later and Doctrine ORM
3.8 or later.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See
[LICENSE](LICENSE).
