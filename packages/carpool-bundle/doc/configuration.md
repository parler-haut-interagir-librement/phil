# Configuration

The bundle's configuration lives under `phil_carpool`:

```yaml
# config/packages/phil_carpool.yaml
phil_carpool:
    max_seats: 7
    cost_sharing:
        currency: CAD
        rate_per_km: '0.54'
    geocoder: Phil\Geo\Geocoding\Geocoder
    directory: App\Carpool\MemberNames
    notifications:
        ride_changed: ~
    purge:
        after_days: 14
        schedule: { enabled: true, time: '04:00' }
```

| Option | Default | What it does |
|---|---|---|
| `enabled` | `true` | Registers the bundle's services; `false` registers none. |
| `entity_manager` | `default` | The Doctrine entity manager of the tables, which the entities are mapped on. |
| `layout` | `@PhilCarpool/layout.html.twig` | The template the pages extend, with the blocks `title` and `content`. |
| `max_seats` | `7` | The most seats a car has for passengers, from 1 to 50. |
| `cost_sharing.currency` | `CAD` | The ISO 4217 code of the currency of the contributions. |
| `cost_sharing.rate_per_km` | `'0.54'` | What a kilometre costs, for the whole car, as a decimal in quotes with no more decimals than the currency has. `'0'` for free rides only. |
| `geocoder` | `null` | A `Geocoder` of `phil/geo` that finds the area typed, to sort the rides by distance. The service of the example is that of `phil/geo-bundle`. |
| `identity` | `null` | A `MemberIdentity`: who reads. The user signed in when null. |
| `access` | `null` | An `EventAccess`: who takes part, who is of the team. The voters when null. |
| `directory` | `null` | A `MemberDirectory`: the names shown. Without it, everyone is "A participant". |
| `meetings` | `null` | A `MemberMeetings`: who is not to share a car. The blocks of `phil/user-blocks-bundle` when null. |
| `messages` | `null` | A `MessageLinks`: the page to write to a member. That of `phil/conversation-bundle` when null. |
| `notifications.seat_requested` | `carpool.seat_requested` | The notification type sent to the driver when a passenger asks for seats. |
| `notifications.seat_proposed` | `carpool.seat_proposed` | To someone waiting, when the team proposes a place. |
| `notifications.seat_accepted` | `carpool.seat_accepted` | To the passenger, when the driver accepts. |
| `notifications.seat_declined` | `carpool.seat_declined` | To the passenger, when the driver says no or takes the seats back. |
| `notifications.seat_withdrawn` | `carpool.seat_withdrawn` | To the driver, when a passenger no longer comes. |
| `notifications.ride_changed` | `carpool.ride_changed` | To the passengers accepted, when the driver changes the ride. |
| `notifications.ride_cancelled` | `carpool.ride_cancelled` | To the passengers, when the ride no longer takes place. |
| `purge.after_days` | `14` | How many days after an event everything is deleted, from 7 to 366: a ride back may leave until a week after it. |
| `purge.schedule.enabled` | `false` | Runs the purge every day on Symfony Scheduler; the Flex recipe turns it on. |
| `purge.schedule.time` | `'04:00'` | Its time of day in UTC, in quotes. |

## The rate per kilometre

The default, 0.54 CAD, comes from Quebec: since October 10, 2020, it is the most that the people carried in a car may pay
together, per kilometre travelled, for the ride to be exempt from the Act respecting remunerated passenger transportation
by automobile (chapter T-11.2, section 168, paragraph 5, and chapter T-11.2, r. 4, section 84). That amount counts there,
not what the ride really costs. The exemption is for a passenger car, whose driver chooses where they go in the end and
takes passengers only along the way: a shuttle is not carpooling. Read the current text before you rely on it.

The regulation also lets parking, tolls and ferries be added; the bundle does not support them yet.

Elsewhere, set the rate according to the law of the place. In many places, a driver who receives more than an amount set
by law, or more than the ride costs, is a paid carrier, with other obligations.

The ceiling per seat stays under the rate, since the driver keeps a share: see [the costs](rides.md#the-costs).
