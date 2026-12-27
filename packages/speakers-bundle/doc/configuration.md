# Configuration

The bundle's configuration lives under `phil_speakers`:

```yaml
# config/packages/phil_speakers.yaml
phil_speakers:
    links:
        keys: ['%env(SPEAKERS_LINK_KEY)%']
        page: 'https://example.org/speakers/space'
        lifetime: 'P90D'
    slides:
        max_bytes: 20971520
        per_talk: 5
    feedback:
        key: '%env(SPEAKERS_FEEDBACK_KEY)%'
    mailer:
        from: 'Spring Days <hello@example.org>'
    attendees: App\Speakers\Attendees
```

| Option | Default | What it does |
|---|---|---|
| `enabled` | `true` | Registers the bundle's services; `false` registers none. |
| `entity_manager` | `default` | The Doctrine entity manager of the tables. |
| `connection` | `default` | The DBAL connection of the tables of the links; that of the entity manager. |
| `layout` | `@PhilSpeakers/layout.html.twig` | The template the pages extend, with the blocks `title` and `content`. |
| `links.keys` | `[]` | The keys that hash the links, 32 bytes or more: the first hashes, every key finds, up to eight. Without one, there is no space. |
| `links.page` | `null` | The absolute address of the route `phil_speakers_space`; needed with a key. |
| `links.parameter` | `token` | The query parameter that carries the token. |
| `links.lifetime` | `P90D` | How long a link opens after the end of the event, or after it is issued when the event is over. |
| `slides.directory` | `%kernel.project_dir%/var/speakers/slides` | Where the files are kept, outside the public directory. |
| `slides.max_bytes` | `52428800` | The largest file. `upload_max_filesize` and `post_max_size` of PHP apply too. |
| `slides.per_talk` | `10` | The most slides a talk has. |
| `slides.inspector` | `null` | A `SlideInspector` that accepts a file before it is kept. |
| `feedback.key` | `null` | The key that hides who gave each feedback, 32 bytes or more. Without it, there is no feedback. |
| `feedback.window` | `P30D` | How long after a talk its feedback is taken. |
| `rate_limit.cache_pool` | `cache.app` | The cache pool that keeps the counts, under `lock.factory` when it is defined. |
| `rate_limit.single_server` | `false` | Whether the application runs on one server: a pool local to it is then accepted in production. |
| `rate_limit.feedback.limit`, `.interval` | `20`, `10 minutes` | The feedback forms one person sends, whatever the talk. |
| `rate_limit.links.limit`, `.interval` | `30`, `1 hour` | The links asked for from one network. |
| `rate_limit.links_per_address.limit`, `.interval` | `3`, `1 day` | The links asked for one email address, whoever asks. |
| `messages.per_talk` | `5` | The most messages to the attendees of a talk; `0` for none. |
| `mailer.from` | `null` | The sender of the mails, `Name <address>`; the headers of the Mailer when null. |
| `attendees` | `null` | An `AttendeeDirectory`: who registered to a talk. Without it, no list and no message. |
| `attendee_identity` | `null` | An `AttendeeIdentity`: who gives feedback; the user signed in when null. |
| `member_profiles` | `null` | A `MemberProfiles`: the public profile of an account; that of `phil/profiles-bundle` when null. |
| `privacy.account_kind` | `user` | The kind of the references of the accounts, for `phil/privacy-bundle` and `phil/profiles-bundle`. |

`links.lifetime` and `feedback.window` are ISO 8601 durations longer than nothing, such as `P90D` or `PT12H`.

Draw each key at random and keep it with the secrets of the application, for instance with `openssl rand -base64 32`.
To change the one of the links, put the new one first and keep the old one until the links expire. Changing
`feedback.key` keeps attendees from finding their feedback again, and an erasure from reaching it: keep it.

## The limits of the public forms

They count on a sliding window and cannot be turned off, only set. Past a limit, the page answers
`429 Too Many Requests` with `Retry-After`, says to wait, and keeps what was typed. A person who gives feedback is
counted by who they are, because a whole audience shares the address of its venue. A network is an IPv4 address, or the
/64 of an IPv6 one. The counts are kept under a keyed hash, never with an address.

Behind a proxy, declare it in `framework.trusted_proxies`: otherwise every visitor has the address of the proxy, and
shares one count.

In the `prod` environment, the container does not build when `rate_limit.cache_pool` is local to each server, such as
the files `cache.app` writes by default: each server would count on its own. Name a pool on a shared store, or say that
there is one server. The Flex recipe says so, `single_server: true`: with several servers, remove it and name the pool:

```yaml
# config/packages/phil_speakers.yaml
phil_speakers:
    rate_limit: { cache_pool: cache.shared }
    # or: rate_limit: { single_server: true }
```
