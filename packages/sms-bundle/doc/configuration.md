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
    consent_connection: default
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
| `consent_store` | `null` | The service of `ConsentStoreInterface`, the application's own store. |
| `consent_connection` | `null` | The Doctrine connection whose table `phil_sms_consent` keeps the records, such as `default`; not with `consent_store`. |
| `replies.stop`, `replies.start`, `replies.help` | `null` | The answer to each keyword received; `null` or a blank text sends none. |
| `remote_event_consumers` | `[]` | The names of the webhooks of `symfony/webhook` whose SMS reports the bundle reads. |

A provider such as Twilio already answers STOP itself on most numbers: leave `replies.stop` empty then, or the
recipient receives two answers.

Proof of consent must outlive the process. With neither `consent_store` nor `consent_connection`, the records live in
memory and are lost at the end of each process: the bundle accepts that outside production only, and refuses to boot in
the `prod` environment.

## The table of the consents

With `consent_connection`, `DbalConsentStore` keeps one row per change in `phil_sms_consent`, only ever added: the
number in E.164, the status, the instant in UTC to the second, the source and the evidence, and for a text received the
SHA-256 of its identifier and when it was sent. With `doctrine/orm`, a
schema listener adds the table to the schema of that connection, so that `doctrine:migrations:diff` writes the
migration that creates it. Without the ORM, `ConsentTable::configure()` gives the table to a migration of your own:

```php
public function up(Schema $schema): void
{
    ConsentTable::configure($schema);
}
```

### Upgrading from 0.2

The table gains two columns that may be null, `message_digest` and `message_at`; every row is kept, and the texts read
before have none. Run the migration **before** the new code answers: until then, no consent is recorded nor read. With
`doctrine/orm`, `doctrine:migrations:diff` writes it. Without, in a migration of your own:

```sql
ALTER TABLE phil_sms_consent ADD message_digest VARCHAR(64) DEFAULT NULL;
ALTER TABLE phil_sms_consent ADD message_at DATETIME DEFAULT NULL; -- TIMESTAMP(0) WITHOUT TIME ZONE on PostgreSQL
```

A row that no longer reads as a change of consent throws `UnreadableConsentRecord` instead of being skipped: a
withdrawal left out would let the next text through.
