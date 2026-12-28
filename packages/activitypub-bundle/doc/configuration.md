# Configuration

The bundle's configuration lives under `phil_activitypub`:

```yaml
# config/packages/phil_activitypub.yaml
phil_activitypub:
    hosts: [example.com]
    local_actors: App\Federation\Actors
    store: doctrine
    connection: default
    key_secret: '%env(ACTIVITYPUB_KEY_SECRET)%'
    delivery: messenger
    delivery_transport: activitypub
    dead_after_days: 7
    fetch_actor: site
    federate_votes: false
    pages:
        actor: site
        notes: App\Federation\PageAnnouncements
    share:
        enabled: true
        layout: 'base.html.twig'
    blocked_instances: [spam.example]
    allowed_instances: []
    signature_max_skew: 300
    user_agent: 'PhilActivitypub/0.1'
    timeout: 5.0
    max_bytes: 1048576
```

| Option | Default | What it does |
|---|---|---|
| `enabled` | `true` | Registers the bundle's services; `false` registers none. |
| `hosts` | `[]` | The hosts of the handles of the site, `name@host`; WebFinger answers for these only. |
| `local_actors` | `null` | The service, written by the application, that returns the actors of the site; without one the bundle registers no service. |
| `store` | `memory` | Where the bundle keeps its data: `memory`, which forgets it at the end of the process, or `doctrine`. |
| `connection` | `default` | The Doctrine DBAL connection of the `doctrine` store. |
| `follower_store` | `null` | Where the followers are kept, when not with the rest: `memory`, or the id of a `FollowerStore` service. |
| `key_secret` | `null` | 32 bytes in base64 that seal the private keys of the `KeyRing` in the `doctrine` store. |
| `delivery` | `immediate` | How the activities leave: `immediate`, within the request and without retry, `messenger`, or `memory`, kept for the tests of an application. |
| `delivery_transport` | `null` | The Messenger transport of the `messenger` delivery, which needs one; it must be asynchronous. |
| `dead_after_days` | `7` | After how many days of silence, from 1 to 365, a server receives one try a day only, with the `messenger` delivery. |
| `fetch_actor` | `null` | The user name of the actor that signs the reading of other servers, for those that answer nobody else. |
| `federate_votes` | `false` | Whether `Votes` sends the votes of the members; any server that receives one reads who voted. |
| `pages.actor` | `null` | The user name of the actor that announces the pages of `phil/publishing`; none announces nothing. |
| `pages.notes` | `null` | The `PageNotes` service that writes the announcement; none announces the address alone. |
| `share.enabled` | `false` | Registers the share page, which needs Twig, the translator, Twig Component and the bundle of the PHIL UX kit. |
| `share.layout` | `@PhilActivitypub/layout.html.twig` | The Twig template the share page extends, with the blocks `title` and `content`. |
| `blocked_instances` | `[]` | The servers whose activities are refused and that receive nothing, subdomains included: domains, such as `spam.example`, accents allowed. An address, a port or a wildcard is refused. |
| `allowed_instances` | `[]` | When set, the only servers federated with, subdomains included, written the same way. |
| `signature_max_skew` | `300` | How many seconds, from 30 to 3600, the date of a signed request may stray from the clock. A request seen already is refused for twice as long. |
| `user_agent` | `PhilActivitypub/0.1` | The `User-Agent` of the requests to other servers. |
| `timeout` | `5.0` | How many seconds another server may stay silent; a whole request lasts twice that at most. |
| `max_bytes` | `1048576` | How many bytes of a document of another server are read, and of a request to an inbox, at most; an activity longer than that does not leave either. |

The `memory` store and the `immediate` delivery let a site try federation out. A site that keeps its followers sets
`store: doctrine`, creates the tables as [Installation](installation.md) shows, and sets `delivery: messenger` with a
transport of its own:

```yaml
# config/packages/messenger.yaml
framework:
    messenger:
        transports:
            activitypub: 'doctrine://default?queue_name=activitypub'
```

Make the secret of the keys with `openssl rand -base64 32`, and keep it out of the repository: with another one, the
keys no longer open.

In debug, and only then, the bundle also federates with `http://localhost`, on any port, so that two sites of one
machine can be tried together.
