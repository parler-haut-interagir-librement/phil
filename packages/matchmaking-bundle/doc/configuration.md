# Configuration

The bundle's configuration lives under `phil_matchmaking`:

```yaml
# config/packages/phil_matchmaking.yaml
phil_matchmaking:
    kind: partners
    store: doctrine
    connection: default
    table_prefix: phil_matchmaking_
    lifetime_days: 30
    reminder_days: 3
    extension_days: 30
    max_extensions: 3
    moderation: after_publication
    reports_to_hide: 3
    minimum_age: ~
    max_open_responses: 100
    participation: guardian_consent
    guardian_feature: matchmaking
    default_acceptance: application
    answer_days: 7
    response_time: false
    contact_secret: '%kernel.secret%'
    contact_url: 'https://example.com/contact'
    contact_code_minutes: 15
```

| Option | Default | What it does |
|---|---|---|
| `enabled` | `true` | Registers the bundle's services; `false` registers none. |
| `kind` | `partners` | The kind of listing a search for partners is; lowercase ASCII segments. |
| `store` | `service` | `service`: the application's `PartnerListings`, `ResponseRecords`, `ResponseStore` and `ContactExchanges`; `doctrine`: four Doctrine DBAL tables; `memory`: the stores in memory, for tests. |
| `connection` | `default` | With `doctrine`, the Doctrine DBAL connection of the tables. |
| `table_prefix` | `phil_matchmaking_` | With `doctrine`, the prefix of `<prefix>listing`, `<prefix>response`, `<prefix>response_record` and `<prefix>contact_exchange`: a lowercase letter then up to 39 lowercase letters, digits or `_`. |
| `lifetime_days` | `30` | How long a search stays published, 1 to 365 days. |
| `reminder_days` | `3` | How many days before its expiry its author is reminded; `0` for no reminder; less than the lifetime. |
| `extension_days` | `30` | How many days one extension adds, 1 to 365. |
| `max_extensions` | `3` | How many times a search may be extended, 0 to 52. |
| `moderation` | `after_publication` | `before_publication`: a moderator approves each search before it shows. |
| `reports_to_hide` | `3` | How many distinct members' reports hide a search until a moderator decides, 1 to 100. |
| `minimum_age` | `null` | The youngest age that may answer any search, 0 to 120; a search may ask for an older one. |
| `max_open_responses` | `100` | How many pending and accepted responses one search takes, 1 to 10 000. |
| `participation` | `guardian_consent` | `guardian_consent`: a minor takes part once a guardian consented; `adults_only`: a member of known age at least `adult_age`. |
| `guardian_feature` | `matchmaking` | The feature of `phil/guardian-consent` a guardian consents to. |
| `adult_age` | `18` | With `adults_only`, the youngest age that takes part, 18 to 120. |
| `default_acceptance` | `application` | How a search whose author chose no mode takes its responses: `application` or `instant`. |
| `answer_days` | `7` | How many days an author has to answer an application before it lapses, 1 to 30. |
| `response_time` | `false` | `true`: shows the response time of the authors who opted in through the application's `ResponseTimeOptIns`. |
| `contact_secret` | `%kernel.secret%` | The secret the QR codes offering a contact are signed under, 16 bytes at least; the codes are signed under a key derived from it, never under the secret itself. |
| `contact_url` | `/matchmaking/contact` | The page of the application that reads a scanned code: an absolute path, or an http(s) address of at most 255 bytes, without query nor fragment. With an address, a phone's camera opens the page. |
| `contact_code_minutes` | `15` | How long such a code works, 1 to 1 440 minutes. |

A bound out of range fails when the container is built, not at the first request.

## The Doctrine store

With `store: doctrine`, the bundle keeps its data in four tables of the connection, added to the schema the ORM
generates when `doctrine/orm` is installed, so that `doctrine:migrations:diff` creates them. Instants are kept in UTC,
to the second. On MySQL and MariaDB, the identifiers compare byte by byte (`utf8mb4_bin`). The role of the application
needs `SELECT`, `INSERT`, `UPDATE` and `DELETE` on the four tables.

