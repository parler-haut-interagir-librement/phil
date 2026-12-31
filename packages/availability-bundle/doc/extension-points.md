# Extension points

## The ports

Alias yours to replace the one of the bundle.

| Port | What it says | By default |
|---|---|---|
| `Application\Contract\CurrentPerson` | Who is reading | The user identifier of the security token |
| `Application\Contract\ResourcePeople` | Which person is which resource | The page of the resource |
| `Phil\Availability\Contract\HolidaySource` | How a feed is read | `phil/calendar-import` |
| `Application\Contract\ComputedHolidays` | Holidays computed rather than read | `phil/almanac-bundle`, when turned on |

```php
namespace App\Availability;

use Phil\AvailabilityBundle\Application\Contract\CurrentPerson;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

#[AsAlias(CurrentPerson::class)]
final readonly class Employee implements CurrentPerson
{
    public function __construct(private Badges $badges) {}

    public function current(): ?string
    {
        return $this->badges->numberOfTheReader();
    }
}
```

A `HolidaySource` that fails throws `HolidaySourceFailed` with a short word, never the address: the message is kept.

## The events

| Event | When |
|---|---|
| `AbsenceRecorded`, `AbsenceChanged`, `AbsenceRemoved` | After the change is written. |
| `ReservationsOverlapped` | An absence recorded or made longer meets reservations already made: their identifiers. |
| `HolidayFeedFailed` | A feed could not be read, with how many times in a row. |

They hold identifiers only. This is where to tell the team, or the people whose reservation must move.

## The rights

`AvailabilityVoter::MANAGE` and `AvailabilityVoter::OWN`, the second with the identifier of a resource or alone. Another voter
can grant them too.

## The templates

Set `layout` to put the pages in the layout of the application, or override one in
`templates/bundles/PhilAvailabilityBundle/`. `_notice.html.twig` is the message to a visitor.
