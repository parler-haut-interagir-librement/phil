# phil/webmention-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/webmention-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/webmention-bundle)

**Send and receive Webmentions with Symfony, beside ActivityPub: each source verified through phil/safe-http, replies
and likes read from microformats2, moderation, and endpoint discovery.**

phil/webmention-bundle is a Symfony bundle. A [Webmention](https://www.w3.org/TR/webmention/) is how one site tells
another that a page links to it: the sending site posts two addresses, the **source**, its page, and the **target**,
the page it links to, to the **endpoint** the target names. The bundle does both sides, written from the W3C
recommendation, with no hosted service between the sites: such a service would see every mention.

**Receiving** comes in two steps, as the recommendation asks. The endpoint checks the request — a public source, a
target among the hosts of the site, two different pages — and keeps the mention, **due** for verification, answering
`202` at once: a request never makes the site read a page while its sender waits. Then `phil:webmention:verify`, run
from a scheduler, reads each source through `phil/safe-http` — public addresses only, time, bytes and redirects
bounded — and checks that it links to the target. When it does, the **h-entry** of the page says what the mention is —
a reply, a like, a repost, a bookmark or a plain mention —, who wrote it, an excerpt and its date. The **approval
policy** then shows it at once, for the trusted domains, or **holds** it for a moderator, since anyone can send a
mention. Sending the same pair again makes it due again: a page that answers `410`, or no longer links to the target,
makes its mention **gone**. A moderator's decision is kept by later verifications.

**Sending** discovers the endpoint of each target — the `Link` header first, then the first `link` or `a` element with
`rel="webmention"` — and posts the source and the target to it. `Sender::sendFor()` takes the content of a page and
tells every page of another site it links to, and, on an update, those its previous version linked to, so that their
receivers can remove a mention that no longer stands. The bundle names its own endpoint by a `Link` header on the
HTML pages of its hosts.

Nothing of the author's site is shown from that site: their photo is not kept, and the bundle shows no avatar, so that
a view of the page tells no other site of the reader.

## Status

| Part | State |
|---|---|
| `PhilWebmentionBundle` and its configuration `phil_webmention` | Implemented and tested |
| The endpoint, `Receiver` and the `Link` header that names it | Implemented and tested |
| `Verifier` and `phil:webmention:verify`: the source read, its link checked, its h-entry read (kind, author, excerpt, date) | Implemented, tested and fuzzed |
| `Mentions`: the mentions shown beside a page, alone or as threads rebuilt whatever order the replies arrive in, those held, a moderator's decision, the erasure of a mention | Implemented and tested |
| `phil:webmention:purge`: the rejected and gone mentions erased past `retention_days` (Law 25) | Implemented and tested |
| The held mentions in the queue of `phil/moderation-bundle`, the shown replies as comments of `phil/comments-bundle` | Implemented and tested |
| The mentions of a person in the export and the erasure of `phil/privacy-bundle` | Implemented and tested |
| `EndpointDiscovery` and `Sender`: the endpoint found, the mentions of a content sent | Implemented, tested and fuzzed |
| The mentions in Doctrine DBAL (one table, added to the ORM's schema) or in memory | Implemented and tested |
| A template that shows the mentions, the sending on the publication event shared with `phil/activitypub-bundle` and `phil/indexnow` | Not written |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing, the route, the table and the scheduled verification. |
| [Configuration](doc/configuration.md) | Every option, with an example. |
| [Receiving](doc/receiving.md) | The endpoint, the verification, what is read of a source, moderation, threads, the purge, the events, and the links with the moderation and the comments. |
| [Sending](doc/sending.md) | The discovery of an endpoint, the sending, the targets of a content, updates and deletions. |
| [Privacy requests](doc/privacy.md) | The export and the erasure of a person's mentions, with `phil/privacy-bundle`. |
| [Extension points](doc/extension-points.md) | The services to replace, and when they are stable. |
| [Testing](doc/testing.md) | The bundle's tests and its fuzz targets. |
| [Reference](doc/reference.md) | Every class and service of the bundle. |
| [Upgrade](UPGRADE.md) | What changes from one minor version to the next, and what to do. |

## Quick start

```php
// config/bundles.php
Phil\WebmentionBundle\PhilWebmentionBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_webmention.yaml
phil_webmention:
    hosts: [example.com]
    trusted_sources: [friend.example]

# config/routes/phil_webmention.yaml
phil_webmention:
    resource: '@PhilWebmentionBundle/config/routes.php'
    prefix: /webmention
```

```sh
# every minute, from cron or Symfony Scheduler
bin/console phil:webmention:verify
# every day
bin/console phil:webmention:purge
```

```php
// beside the page: the mentions shown
foreach ($mentions->threadsFor('https://example.com/post') as $thread) {
    // $thread->mention->kind, ->author?->name, ->author?->url, ->content, ->source; $thread->replies, threads too
}

// once the page is published, or changed
$sender->sendFor(Url::fromString('https://example.com/post'), $html, $previousHtml);
```

## Requirements

PHP 8.5 or later with the DOM, libxml, mbstring, sodium and URI extensions, Symfony 8.2.2 or later with Doctrine DBAL 4,
a PSR-20 clock service (FrameworkBundle registers one with `symfony/clock`), `phil/safe-http` and `phil/url`.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
