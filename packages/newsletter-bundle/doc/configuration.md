# Configuration

The bundle's configuration lives under `phil_newsletter`:

```yaml
# config/packages/phil_newsletter.yaml
phil_newsletter:
    secret: '%env(NEWSLETTER_SECRET)%'
    connection: doctrine.dbal.default_connection
    check_mail_domain: true
    site: default
    sites:
        default: { base_url: 'https://example.com' }
    default_profile: news
    profiles:
        news:
            from: 'news@example.com'
            from_name: 'Example'
            reply_to: 'hello@example.com'
            identity: { name: 'Example Inc.', mailing_address: '1 Main Street, Montréal QC H2X 1Y4', contact: 'hello@example.com' }
            transport: newsletter
            unsubscribe_mailbox: 'leave@example.com'
            window: { days: [1, 2, 3, 4, 5], from: '09:00', until: '17:00', timezone: 'America/Toronto' }
            daily_cap: 5000
            rate: 120
            domain_rates: { gmail.com: 60, outlook.com: 60 }
            authentication: { dkim_selectors: [s1, s2], spf_includes: ['_spf.provider.example'], return_path: 'bounces.example.com' }
    clicks:
        minimum_seconds: 10
    bounces:
        soft_threshold: 3
        verp: { local_part: bounces, domain: 'example.com', separator: '+' }
        imap: { host: 'imap.example.com', port: 993, user: 'bounces@example.com', password: '%env(BOUNCES_PASSWORD)%', folder: INBOX, delete: false }
        remote_event_consumers: [mail_provider]
    rate_limiter_storage: cache.rate_limiter
    subscription:
        rate_limit:             # "rate_limit: false" turns the limits off
            per_ip: { limit: 10, interval: '1 hour' }
            per_address: { limit: 5, interval: '1 hour' }
            resend_delay: '5 minutes'
    confirmation:
        link_lifetime: '7 days'
        expire_after: '30 days'
    retention:
        recipients: '13 months'
        ended: '30 days'
    inactivity:          # off unless it is there
        ask_after: '18 months'
        stop_after: '30 days'
    consent:
        form_version: '2026-12'
        proof_years: 3
    webhooks:
        crm: { url: 'https://crm.example.com/hooks/newsletter', events: [confirmed, unsubscribed] }
    render_budget:
        max_value_bytes: 1048576
        max_total_bytes: 16777216
        max_loop_items: 10000
    preview_role: ROLE_EDITOR
    approval:
        required: true
        role: ROLE_NEWSLETTER_APPROVER
        four_eyes: true
    circuit_breaker:            # "circuit_breaker: false" turns it off
        minimum: 100
        transport_failure_rate: 10
        bounce_rate: 5
        complaint_rate: 0.3
    before_sending:             # "before_sending: false" turns it off
        authentication: true
        complaint_rate: 0.3
        complaint_minimum: 100
        complaint_days: 30
```

| Option | Default | What it does |
|---|---|---|
| `enabled` | `true` | Registers the bundle's services; `false` registers none. |
| `secret` | `%kernel.secret%` | The key of the signed links, the VERP tags and the suppression hashes: at least 16 bytes, never a placeholder that begins with `change-me` or `changeme`. The keys of the VERP tags and of the suppression hashes are derived from its value at run time, an environment variable included. Before you change it, see [Changing the secret](#changing-the-secret). |
| `previous_secrets` | `[]` | The keys `secret` replaced, newest first, seven at most: what was signed or hashed under them is still read. |
| `previous_links` | `true` | Whether the links and the return paths signed under `previous_secrets` still work; `false` when one of them leaked. |
| `connection` | `doctrine.dbal.default_connection` | The DBAL connection of the tables. |
| `check_mail_domain` | `true` | Whether the worker that sends the confirmation of a double opt-in asks the DNS first that the address's domain receives mail, and refuses the subscription when it does not; the request never waits on the DNS. |
| `site` | `default` | The site of a standalone application. |
| `sites.<key>.base_url` | — | Each site's base address, before the paths of the links in messages. A list of a site without one is refused, with `SiteWithoutBaseUrl`: the host of the router is never used. See [Sites](subscriptions.md#sites). |
| `default_profile` | `default` | The profile of a list without its own, and of a template sent on its own. |
| `profiles.<name>` | one profile `default` from `newsletter@example.com` | The sender profiles. See [Campaigns](campaigns.md#sender-profiles). |
| `clicks.minimum_seconds` | `10` | A click this soon after its message was sent is a machine's, not counted. |
| `bounces.soft_threshold` | `3` | Soft bounces in a row after which an address counts as bounced. |
| `bounces.verp` | off | The signed return path of each message, so that a bounce names its delivery. |
| `bounces.imap` | off | The bounce mailbox, read over implicit TLS (port 993, RFC 8314; no STARTTLS) every five minutes. Accepted without `bounces.verp`, but then its reports change no subscriber, and `phil:newsletter:fetch-bounces` warns so. |
| `bounces.remote_event_consumers` | `[]` | The webhook route names of the mail providers whose events the bundle consumes; one name alone is accepted, here or as `remote_event_consumer`. See [Providers' webhooks](bounces.md#providers-webhooks). |
| `rate_limiter_storage` | `cache.rate_limiter` | The cache pool the pace and the limits of the subscription form are counted in; shared by every worker and web server. |
| `subscription.rate_limit.enabled` | `true` | Limits the public subscription form and the confirmations of a double opt-in; `rate_limit: false` turns the limits off. See [The limits of the form](subscriptions.md#the-limits-of-the-form). |
| `subscription.rate_limit.per_ip.limit`, `.interval` | `10`, `1 hour` | Subscriptions per client address, or IPv6 /64 network, in each interval. |
| `subscription.rate_limit.per_address.limit`, `.interval` | `5`, `1 hour` | Subscriptions per address typed, on each site, subscribed or not, in each interval. |
| `subscription.rate_limit.resend_delay` | `5 minutes` | The delay before another confirmation of the same list goes to the same subscriber. |
| `confirmation.link_lifetime` | `7 days` | How long the link of the confirmation works. |
| `confirmation.expire_after` | `30 days` | How long a subscription nobody confirms is kept, no shorter than `link_lifetime`; `null` for ever. See [Lists and subscribers](subscriptions.md#lists-and-subscribers). |
| `retention.recipients` | `13 months` | How long the messages sent to each person and their clicks are kept; `null` for ever. See [How long it is kept](tracking.md#how-long-it-is-kept). |
| `retention.ended` | `null` | How long a subscription is kept once the person left the list, with their address when they have no other; `null` for ever. The proof of the consent stays. See [Lists and subscribers](subscriptions.md#lists-and-subscribers). |
| `inactivity` | off | Asks once whoever has done nothing for long whether they stay, then ends the subscriptions of those who do not answer. See [Subscribers who go silent](subscriptions.md#subscribers-who-go-silent). |
| `inactivity.ask_after` | `12 months` | How long without an action before the person is asked. |
| `inactivity.stop_after` | `30 days` | How long they have to answer once the message left. |
| `consent.form_version` | `1` | The version of the form kept with each consent, 64 characters at most: change it when the text or the template of a page changes. See [The proof of consent](subscriptions.md#the-proof-of-consent). |
| `consent.proof_years` | `3` | How many years the proof of a consent is kept after its withdrawal, from 3 to 10. |
| `webhooks.<name>` | none | Receivers of the audience events; `events` empty sends all. Needs `phil/standard-webhooks-bundle`. |
| `render_budget.max_value_bytes` | `1048576` (1 MiB) | The bytes of each string one render of a template produces. See [Templates of administrators and members](campaigns.md#templates-of-administrators-and-members). |
| `render_budget.max_total_bytes` | `16777216` (16 MiB) | The bytes of all the strings of one render together. |
| `render_budget.max_loop_items` | `10000` | The items all the loops of one render walk together. |
| `preview_role` | `ROLE_ADMIN` | The role the preview of the editor answers. |
| `approval.required` | `true` | Whether a campaign is sent, or started at its time, only once approved. See [Approval](campaigns.md#approval). |
| `approval.role` | `ROLE_NEWSLETTER_APPROVER` | The role that approves campaigns. |
| `approval.four_eyes` | `false` | Whether the approver must be someone who neither wrote nor edited the campaign. |
| `circuit_breaker.enabled` | `true` | Pauses a send run whose transport failures, bounces or complaints climb; `circuit_breaker: false` turns it off. See [Send runs and the circuit breaker](campaigns.md#send-runs-and-the-circuit-breaker). |
| `circuit_breaker.minimum` | `100` | The messages tried, since the run started or was resumed, before the shares are read. |
| `circuit_breaker.transport_failure_rate` | `10` | The share of attempts the mail transport refused, in percent, past which the run pauses. |
| `circuit_breaker.bounce_rate` | `5` | The share of messages sent that bounced, in percent, past which the run pauses. |
| `circuit_breaker.complaint_rate` | `0.3` | The share of messages sent reported as spam, in percent, past which the run pauses. |
| `before_sending.enabled` | `true` | Pauses the run of a campaign before its first message when its sender profile may not send; `before_sending: false` turns it off. See [The check before sending](campaigns.md#the-check-before-sending). |
| `before_sending.authentication` | `true` | Whether the SPF, DKIM and DMARC of the profile, read in the DNS, must pass and align. A confirmation or a template sent on its own leaves anyway, with a warning in the log. |
| `before_sending.complaint_rate` | `0.3` | The share of the recent messages of the profile reported as spam, in percent, past which it is blocked. |
| `before_sending.complaint_minimum` | `100` | The recent messages sent before that share is read. |
| `before_sending.complaint_days` | `30` | How many days back the send runs are read. |

Each profile:

| Key | Default | What it does |
|---|---|---|
| `from`, `from_name` | — , `''` | The sender. |
| `identity.name`, `.mailing_address`, `.contact` | — | Who sends: the name they do business under, their mailing address, and a telephone number, an email address or a web address to reach them, 500 characters at most each. Without the three, the profile sends nothing. See [The identification of the sender](campaigns.md#the-identification-of-the-sender). |
| `reply_to` | `null` | The reply address. |
| `transport` | `null` | A transport of `framework.mailer.transports`, chosen with `X-Transport`; the default transport otherwise. |
| `unsubscribe_mailbox` | `null` | An address added to `List-Unsubscribe` as a `mailto:`. |
| `window` | every day, all day, UTC | The days (1 for Monday to 7) and hours messages go out in. |
| `daily_cap` | `null` | The messages sent at most in a day. |
| `rate` | `120` | Messages per minute to one recipient domain. |
| `domain_rates` | none | Messages per minute to the domains named. |
| `authentication.dkim_selectors` | none | The selectors the transport signs with, without `._domainkey`; without one, `before_sending.authentication` blocks the profile. |
| `authentication.spf_includes` | none | The domains the SPF record includes, such as the provider's. |
| `authentication.return_path` | the domain of `bounces.verp` when it is on, else the domain of `from` | The domain bounces go to, when the provider rewrites it. |

## Changing the secret

```yaml
phil_newsletter:
    secret: '%env(NEWSLETTER_SECRET)%'
    previous_secrets: ['%env(NEWSLETTER_FORMER_SECRET)%']
```

Put the new value in `secret` and the old one first in `previous_secrets`: the links and the return paths of the
messages sent still work, the suppressed addresses stay suppressed, and the proofs of consent are found. Without it, a
new secret breaks every unsubscription link, and lets the newsletter write again to an erased address that had
complained. Keep the old value there as long as you keep suppressed addresses: the hash of an erased address cannot be
written again without the address.

**When the old secret leaked**, whoever holds it can sign links and return paths: set `previous_links: false`, which
refuses them and keeps the rest. The unsubscription links already sent then stop working.

The counts of [the limits of the form](subscriptions.md#the-limits-of-the-form) start again from zero. If the secret
already changed, putting the former value back in `previous_secrets` finds the suppressions and the proofs again.

## The provider's ceiling

The pace of a profile, `rate` and `domain_rates`, spares the reputation of the sender with each recipient domain, and
`daily_cap` bounds one profile. Neither sees the other senders of the same provider account: the notifications, the
receipts or the account emails of the application go out through the same Mailer transport. The ceiling of that
account belongs on the transport itself, with the `rate_limiter` key of a Mailer transport, which names a limiter of
`framework.rate_limiter` and is shared by every package that sends through it:

```yaml
framework:
    rate_limiter:
        mail_provider:
            policy: sliding_window
            limit: 600
            interval: '1 minute'
    mailer:
        transports:
            newsletter:
                dsn: '%env(NEWSLETTER_MAILER_DSN)%'
                rate_limiter: mail_provider
```

The two complement each other: the profile paces each domain, the transport keeps the whole account under its
provider's limit. A message the transport's limiter refuses is sent again once that limiter allows it; it is neither a
failure of its delivery nor one the circuit breaker counts. A confirmation of a double opt-in is retried by Messenger
after the limiter's delay, whatever the retry strategy of its transport.
