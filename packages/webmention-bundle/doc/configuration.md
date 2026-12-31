# Configuration

The bundle's configuration lives under `phil_webmention`:

```yaml
# config/packages/phil_webmention.yaml
phil_webmention:
    enabled: true
    hosts: [example.com, www.example.com]
    trusted_sources: [friend.example]
    approve_all: false
    max_due: 1000
    max_targets: 50
    retention_days: 30
    advertise: true
    user_agent: 'PhilWebmention/0.1'
    timeout: 5.0
    max_bytes: 1048576
    store: doctrine
    connection: default
    comments:
        subjects: null
    privacy:
        subjects: null
```

| Option | Default | What it does |
|---|---|---|
| `enabled` | `true` | Registers the bundle's services; `false` registers none. |
| `hosts` | `[]` | The hosts of the site whose pages accept mentions, compared exactly: `example.com` is not `www.example.com`. None accepts nothing: every mention is refused. |
| `trusted_sources` | `[]` | The domains whose mentions are shown once verified, their subdomains included; those of any other domain are held for a moderator. |
| `approve_all` | `false` | Shows every verified mention at once, for a site that moderates after the fact. |
| `max_due` | `1000` | How many mentions may wait for verification; past it, the endpoint answers `429` with `Retry-After`. |
| `max_targets` | `50` | How many targets `Sender::sendFor()` tells, at most, for one content and its previous version. |
| `retention_days` | `30` | How many days, at least 1, a rejected or gone mention is kept before `phil:webmention:purge` erases it. |
| `advertise` | `true` | Names the endpoint by a `Link` header on the successful HTML pages of `hosts`. |
| `user_agent` | `PhilWebmention/0.1` | The `User-Agent` of the reads and the posts. |
| `timeout` | `5.0` | How many seconds, from 0.1 to 60, another site may stay silent; a whole read lasts twice that at most. |
| `max_bytes` | `1048576` | How many bytes of a page are read, from 1 KiB to 64 MiB; a page longer is read to that point. |
| `store` | `doctrine` | Where the mentions are kept: `doctrine`, or `memory` for tests. |
| `connection` | `default` | The Doctrine DBAL connection of the table. |
| `comments.subjects` | `null` | The service, a `Infrastructure\Comments\CommentSubjects`, that names the resource of a page: its shown replies become comments of `phil/comments-bundle`, whose bundle must be registered. `null` keeps them mentions. |
| `privacy.subjects` | `null` | The service, an `Application\Contract\MentionSubjects`, that gives the addresses of the person a request of `phil/privacy-bundle` is about. `null` reads the identifier of the request as their address. |

With `phil/moderation-bundle` registered, nothing more is configured: a held mention waits in its queue.
