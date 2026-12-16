# Configuration

The bundle's configuration lives under `phil_inbound_mail`:

```yaml
# config/packages/phil_inbound_mail.yaml
phil_inbound_mail:
    enabled: true
    trusted_servers: ['mx.example.org']
    unauthenticated: hold
    unknown_sender: hold
    sender_directory: App\Mail\Members
    scanner: Phil\UploadScan\Contract\Scanner
    on_scan_error: reject
    max_bytes: 26214400
    max_depth: 12
    public_suffix_list: '%kernel.project_dir%/var/public_suffix_list.dat'
    reply_secret: '%env(INBOUND_MAIL_REPLY_SECRET)%'
    store:
        type: filesystem
        directory: '%kernel.project_dir%/var/inbound-mail'
        encrypt: true
        key: inbound-mail
        kms: ~
        retention: P30D
    webhook:
        tolerance: 300
        ses:
            enabled: false
            http_client: http_client
    imap:
        enabled: true
        host: imap.example.org
        port: 993
        user: support@example.org
        password: '%env(INBOUND_MAIL_IMAP_PASSWORD)%'
        folder: INBOX
        delete: false
        limit: 50
    helpdesk:
        enabled: true
        queue: support
        requesters: App\Mail\Requesters
        subject_window: P90D
    routes:
        - { name: support, address: 'support@example.org', handler: App\Mail\SupportHandler }
        - { name: spaces, address: '*@spaces.example.org', handler: App\Mail\SpaceHandler }
```

| Option | Default | What it does |
|---|---|---|
| `enabled` | `true` | Registers the bundle's services; `false` registers none. |
| `trusted_servers` | `[]` | The authentication service identifiers of the receiving servers whose `Authentication-Results` are read. |
| `unauthenticated` | `hold` | What becomes of a message no trusted result authenticates: `hold` or `reject`. A DMARC failure is always rejected. |
| `unknown_sender` | `hold` | What becomes of an authenticated author the sender directory does not know: `accept`, `hold` or `reject`. |
| `sender_directory` | `null` | The service of a `SenderDirectoryInterface`; without one, no author is looked up. |
| `scanner` | `null` | The service of a `Phil\UploadScan\Contract\Scanner`; without one, every attachment counts as not scanned. |
| `on_scan_error` | `reject` | An attachment that could not be scanned: `reject` it, or `accept_and_flag` it; its message is held either way. |
| `max_bytes` | `26214400` | The largest message received, from 1 KiB to 64 MiB. |
| `max_depth` | `12` | How deeply the parts of a message nest, the message itself counted, from 2 to 64; a deeper message is held for `too_deeply_nested`. |
| `public_suffix_list` | `null` | The file of the public suffix list, which the application keeps up to date; DKIM and SPF then align as DMARC's relaxed alignment does. |
| `reply_secret` | `null` | The secret of the signed reply addresses, at least 32 bytes; without it, none is written or read. |
| `store.type` | `filesystem` | `filesystem`, `memory` (tests only) or `service`. |
| `store.service` | `null` | The service of a `RawMessageStoreInterface`, for the type `service`. |
| `store.directory` | `%kernel.project_dir%/var/inbound-mail` | The directory of the filesystem store. |
| `store.encrypt` | `true` | Whether the filesystem store seals the messages through the KeyManagement component. |
| `store.key` | `null` | The master key of the KMS that seals them; required while `encrypt` is on. |
| `store.kms` | `null` | The service of a KeyManagement client, such as `key_management.vault`; its default client otherwise. |
| `store.retention` | `P30D` | How long a raw message is kept, an ISO 8601 duration of at least one hour. |
| `webhook.tolerance` | `300` | How many seconds a relay's or Mailgun's signature stays valid, either way, from 30 to 3,600. |
| `webhook.ses.enabled` | `false` | Registers the parser of Amazon SES through SNS. |
| `webhook.ses.http_client` | `http_client` | The service of the HTTP client that fetches SNS's certificates and confirms its subscriptions. |
| `imap.enabled` | `false` | Registers the mailbox and `phil:inbound-mail:fetch`. |
| `imap.host`, `imap.user`, `imap.password` | | The server, over implicit TLS, its certificate checked, and the account; required. |
| `imap.port` | `993` | The port of implicit TLS. |
| `imap.folder` | `INBOX` | The folder read. |
| `imap.delete` | `false` | Whether a message kept is deleted from the mailbox, instead of marked read. |
| `imap.limit` | `50` | How many messages one reading takes, from 1 to 1,000. |
| `helpdesk.enabled` | `false` | Registers `HelpdeskReplies`, for a route to name as its handler. |
| `helpdesk.queue` | `support` | The queue a mail that answers no request opens one in. |
| `helpdesk.requesters` | | The service of a `RequesterDirectoryInterface`; required. |
| `helpdesk.subject_window` | `P90D` | How recently a request changed to take a reply by its subject alone; `null` never files by subject. |
| `routes` | `[]` | The routes, tried in their order: `name`, `address` (`local@domain` or `*@domain`) and `handler`. |

A route's name is 1 to 64 lowercase letters, digits, dots, hyphens or underscores, unique; its address takes no
sub-address, since it takes them all; its handler is the service of an `InboundMailHandlerInterface`. A route the
bundle cannot use stops the container with its reason.

The public suffix list is published at `https://publicsuffix.org/list/public_suffix_list.dat`; the bundle never fetches
it. Download it with the application, once a week for instance, and point `public_suffix_list` at the file: it is read
when the receiver is built, and a file missing or empty stops it with `InvalidPublicSuffixList`.
