# Configuration

The bundle's configuration lives under `phil_sms`:

```yaml
# config/packages/phil_sms.yaml
phil_sms:
    enabled: true
    from: '+15145550100'
    require_mobile: true
    max_segments: 10
    default_region: CA
    consent_store: App\Sms\DoctrineConsentStore
    replies:
        stop: 'You will receive no more texts. Reply START to resume.'
        start: 'Welcome back. Reply STOP to stop the texts.'
        help: 'Texts of the club. Reply STOP to stop them.'
    remote_event_consumers: [twilio]
```

| Option | Default | What it does |
|---|---|---|
| `enabled` | `true` | Registers the bundle's services; `false` registers none. |
| `from` | `null` | The sender's number or name, for the texts sent and the replies; `null` leaves it to the transport. |
| `require_mobile` | `true` | Refuses a number its numbering plan does not give as mobile (or as fixed line or mobile, as in North America). |
| `max_segments` | `10` | The most segments a text sent may take, from 1 to 255. |
| `default_region` | `null` | The ISO 3166-1 alpha-2 country, in capitals, of the numbers a provider reports without their country code. |
| `consent_store` | `null` | The service of `ConsentStoreInterface`; `null` keeps the records in memory, lost at the end of the process. |
| `replies.stop`, `replies.start`, `replies.help` | `null` | The answer to each keyword received; `null` or a blank text sends none. |
| `remote_event_consumers` | `[]` | The names of the webhooks of `symfony/webhook` whose SMS reports the bundle reads. |

A provider such as Twilio already answers STOP itself on most numbers: leave `replies.stop` empty then, or the
recipient receives two answers.

Proof of consent must survive the process: give an application store to `consent_store` in production. The bundle
ships none backed by a database yet.
