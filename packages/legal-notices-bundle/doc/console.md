# Console

## phil:legal-notices:check

```sh
bin/console phil:legal-notices:check
```

Lists, one line each, what the public documents lack: a field of the identity a document requires
(`missing_field`), a body the renderer refuses (`unreadable_body`), a placeholder without a value
(`unknown_placeholder`). It exits with `1` when there is any, so that a deployment stops on it.

It also notes each value of today that a version replaced or withdrawn shows (`unfrozen_placeholder`), which does not
change its exit code.

## phil:legal-notices:freeze

```sh
bin/console phil:legal-notices:freeze privacy_policy 2
```

Writes the values the placeholders of a version have today, as the `values` to paste under that version in the
configuration. It changes no file. Run it for each version before you change the publisher, a retention period or the name
of a cookie category; the values the version already keeps stay. What has already changed is written by hand.

```yaml
# privacy_policy, version 2
values:
    en:
        publisher_name: "Example Inc."
        retention.R-001: "2 years"
```

## phil:legal-notices:announce

```sh
bin/console phil:legal-notices:announce --days=1
```

Dispatches `Phil\LegalNotices\Event\DocumentPublished` for each version whose publication date falls in the last
`--days` days, 1 to 366, and prints it. It keeps nothing: run once a day by a scheduler, each version is announced
once. A listener tells the members, clears a cache or records the change.

```php
#[AsEventListener]
public function __invoke(DocumentPublished $event): void
{
    $this->bus->dispatch(new TellMembers($event->type, $event->version));
}
```
