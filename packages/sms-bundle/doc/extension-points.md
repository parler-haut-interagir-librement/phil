# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Keep the consent records in a database | Name a Doctrine connection in `phil_sms.consent_connection`, or implement `Domain\Contract\ConsentStoreInterface` and name the service in `phil_sms.consent_store` |
| Send through another transport | Configure the texter of `symfony/notifier`; the bundle uses whatever `TexterInterface` is |
| React to a text sent or received | Listen to `SmsSent` or `SmsReceived` |
| React to a change of consent | Listen to `RecipientOptedOut` or `RecipientOptedIn` |
| Say which numbers a member has, for `phil/privacy-bundle` | Implement `Application\Contract\SubjectPhones` and alias it to your service |
| Follow the delivery of a text | Listen to `DeliveryReported`, and name the provider's webhook in `remote_event_consumers` |

A store adds every record and never changes nor removes one: `latest()` gives the last record of a number, `history()`
all of them, the oldest first. The events are dispatched through the `event_dispatcher` service, when there is one.

## Access and erasure requests

With `phil/privacy-bundle` 0.6.4 or later, the module `sms` gives, for each number of the person, every change of consent:
its status, instant, source and evidence, and when the message was sent. An erasure withdraws a consent that still holds,
with the source `Erasure`, and keeps the history: it is the proof of the texts already sent, and a number without a
record counts as consenting. A number nobody asked gets no record.

The consents are kept by number. By default, only a request whose identifier is itself a number in E.164 finds them.
Unless your member identifiers are phone numbers, implement `SubjectPhones`:

```php
use Phil\Phone\PhoneNumber;
use Phil\SmsBundle\Application\Contract\SubjectPhones;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

#[AsAlias(SubjectPhones::class)]
final readonly class MemberPhones implements SubjectPhones
{
    public function __construct(private Members $members)
    {
    }

    public function phonesOf(string $subject): array
    {
        $phone = $this->members->find($subject)?->phone;

        return null === $phone ? [] : [PhoneNumber::parse($phone, 'CA')];
    }
}
```

Erase the member's profile after this module: once their number is gone, nothing links them to their consents.
