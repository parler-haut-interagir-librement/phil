# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Keep the consent records in a database | Name a Doctrine connection in `phil_sms.consent_connection`, or implement `Domain\Contract\ConsentStoreInterface` and name the service in `phil_sms.consent_store` |
| Send through another transport | Configure the texter of `symfony/notifier`; the bundle uses whatever `TexterInterface` is |
| React to a text sent or received | Listen to `SmsSent` or `SmsReceived` |
| React to a change of consent | Listen to `RecipientOptedOut` or `RecipientOptedIn` |
| Follow the delivery of a text | Listen to `DeliveryReported`, and name the provider's webhook in `remote_event_consumers` |

A store adds every record and never changes nor removes one: `latest()` gives the last record of a number, `history()`
all of them, the oldest first. The events are dispatched through the `event_dispatcher` service, when there is one.
