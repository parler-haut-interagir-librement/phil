# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

## The ports

Write a service that implements the port, in `Phil\CarpoolBundle\Application\Contract`, and name it in the option:

| Port | Option | What it says |
|---|---|---|
| `MemberIdentity` | `identity` | Who reads |
| `EventAccess` | `access` | Who takes part in an event, who is of its team |
| `MemberDirectory` | `directory` | The names shown |
| `MemberMeetings` | `meetings` | Who is not to share a car |
| `MessageLinks` | `messages` | The page to write to a member |

Replace the storage by an alias of `Phil\CarpoolBundle\Domain\Contract\CarpoolRepository` to your own service.

### The names

An example, where `MemberRepository` is yours:

```php
namespace App\Carpool;

use App\Repository\MemberRepository;
use Phil\CarpoolBundle\Application\Contract\MemberDirectory;

final readonly class MemberNames implements MemberDirectory
{
    public function __construct(private MemberRepository $members)
    {
    }

    public function names(array $members): array
    {
        $names = [];

        foreach ($this->members->findBy(['id' => $members]) as $member) {
            $names[$member->id] = $member->displayName;
        }

        return $names;
    }
}
```

## The events

Dispatched through the PSR-14 dispatcher once the change is written, in `Phil\CarpoolBundle\Domain\Event`. They carry
identifiers only.

| Event | Identifiers |
|---|---|
| `RideOffered` | `event`, `ride` |
| `RideChanged` | `event`, `ride`, `passengers` accepted |
| `RideCancelled` | `event`, `ride`, `driver`, `passengers` accepted, waiting for an answer or proposed a place |
| `SeatRequested` | `event`, `ride`, `request`, `driver` |
| `SeatProposed`, `SeatAccepted` | `event`, `ride`, `request`, `passenger` |
| `SeatDeclined` | `event`, `ride`, `request`, `passenger`, and `wasAccepted` |
| `SeatWithdrawn` | `event`, `ride`, `request`, `driver`, and `wasAccepted` |
| `PassengerWaiting` | `event`, `waiting` |

## The notifications

With `phil/notifications-bundle`, declare the types you want sent; one that is not declared sends nothing:

```yaml
# config/packages/phil_notifications.yaml
phil_notifications:
    types:
        carpool.seat_requested: { channels: [site, email] }
        carpool.seat_proposed: { channels: [site, email] }
        carpool.seat_accepted: { channels: [site, email] }
        carpool.seat_declined: { channels: [site, email] }
        carpool.seat_withdrawn: { channels: [site, email] }
        carpool.ride_changed: { channels: [site, email] }
        carpool.ride_cancelled: { channels: [site, email] }
```

A notification is about the ride, `carpool_ride`, or about the event when the ride is cancelled, `carpool_event`.
`CarpoolSubjects` gives its label and its page. The pages of `phil/notifications-bundle` need its option
`current_recipient`: give the identifier that the carpool knows. The members need [stable
identifiers](privacy.md#members-who-blocked-each-other). What it says is in the templates of the type, which you write.

## The templates

The pages extend the template named by `layout`, which defines the blocks `title` and `content`. To change a page, copy
its template to `templates/bundles/PhilCarpoolBundle/`: each begins with the list of its variables. Everything written
by a person is escaped: never add `|raw` to it.

The sentences are in the domain `phil_carpool`.

## The stylesheet

The bundle's layout has no inline style, so a strict content security policy holds. It loads
`bundles/philcarpool/carpool.css`, which `bin/console assets:install` publishes and AssetMapper serves too, and follows
the light or dark theme of the reader. A layout of the application may load the same sheet: its rules apply inside an
element of the class `phil-carpool`.
