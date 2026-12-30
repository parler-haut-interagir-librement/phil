# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Phil\SmsBundle\PhilSmsBundle` | The bundle: its configuration `phil_sms` and its services. |
| `Application\SmsSender` | Sends a text after its checks; `preview()` counts its segments, its parameters in it. A public service. |
| `Application\SmsReceiver` | Reads a text received: its keyword, the consent, the reply, the event. A public service. |
| `Application\Consents` | The consent of each number and its proof: `optOut()`, `optIn()`, `isOptedOut()`, `history()`, `key()`. A public service. |
| `Application\Contract\SubjectPhones` | The numbers of a person, for their access and erasure requests; the application implements it. |
| `Domain\Segments` | Counts the alphabet, units and segments of a text. |
| `Domain\SegmentCount` | What `Segments::count()` gives: `encoding`, `units`, `segments`, `ucs2Triggers`, `isUcs2BecauseOfOneCharacter()`. |
| `Domain\Encoding` | GSM-7 or UCS-2, with the size of a lone and of a concatenated segment. |
| `Domain\Keyword` | STOP, START or HELP; `fromMessage()` reads one from a whole message. |
| `Domain\InboundSms` | A text received: sender, body, instant, the number it was sent to, the provider's identifier. |
| `Domain\ConsentRecord` | A change of consent kept as proof. |
| `Domain\ConsentStatus` | Opted in or opted out. |
| `Domain\ConsentSource` | A keyword, a provider report, the application, or an erasure request. |
| `Domain\DeliveryStatus` | Delivered, failed or clicked. |
| `Domain\Contract\ConsentStoreInterface` | Where the consent records are kept. |
| `Domain\Event\SmsSent`, `SmsReceived`, `RecipientOptedOut`, `RecipientOptedIn`, `DeliveryReported` | The events. |
| `Domain\Exception\SmsExceptionInterface` | Every exception of the package: `InvalidSms`, `NumberRefused`, `RecipientOptedOut`, `UnreadableConsentRecord`. |
| `Infrastructure\Doctrine\DbalConsentStore` | The records in the table `phil_sms_consent`, through DBAL; the store of `consent_connection`. |
| `Infrastructure\Doctrine\ConsentTable` | The table of the records, for a migration. |
| `Infrastructure\Doctrine\ConsentSchemaListener` | Adds the table to the schema the ORM generates for the connection. |
| `Infrastructure\Memory\InMemoryConsentStore` | The records in memory, reset between requests; the default store outside production. |
| `Infrastructure\Privacy\SmsPrivacy` | With `phil/privacy-bundle`: the module `sms` of its requests. |
| `Infrastructure\Privacy\SubjectIsPhone` | The default `SubjectPhones`: the identifier of the request is the number, in E.164. |
| `Infrastructure\RemoteEvent\SmsEventConsumer` | Reads the SMS reports of a webhook; one service, `phil_sms.remote_event_consumer.<name>`, per name configured. |

The namespaces above are under `Phil\SmsBundle\`.
