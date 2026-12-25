# Rides

## The event

`CarpoolEvents::save()` opens the carpool of an event under the identifier your application gives it — letters, digits,
`.`, `_` and `-`, 64 at most —, or changes the event. Call it again when its name or its dates change: the rides stay as
they are, and their drivers change their time.

A ride to the event leaves from a week before it until it ends; a ride back, from its start until a week after it.

## Offering

`Rides::offer()` takes a `RideOffer`; `Rides::offerBothWays()` takes two, and the rides point to each other.

| Value | Bounds | Who reads it |
|---|---|---|
| Departure | In the future, around the event | Every participant |
| Area: a neighbourhood, a town | 120 characters | Every participant |
| Meeting point | 500 characters | The driver and the passengers accepted |
| Seats | 1 to `max_seats` | Every participant |
| Kilometres, one way | 1 to 10,000 | Every participant |
| Contribution per seat | See [the costs](#the-costs) | Every participant |
| What the car offers, from a closed list | — | Every participant |

A driver offers 10 rides at most at an event, which holds 1,000 at most.

`Rides::change()` replaces the offer. Once passengers are accepted, the seats never go under those taken and the
contribution never goes up. `Rides::cancel()` deletes the ride and its requests; the ride the other way stays.

## Asking and answering

| Call | By | What it does |
|---|---|---|
| `Seats::ask()` | Passenger | Asks for seats; with `bothWays: true`, in the ride the other way too, or in neither |
| `Seats::accept()` | Driver | Gives the seats, unless the passenger is [kept apart](privacy.md#members-who-blocked-each-other) from someone in the car |
| `Seats::decline()` | Driver | Says no, or takes the seats back; the passenger does not ask for this ride again |
| `Seats::reconsider()` | Driver | Undoes the refusal: the request waits for an answer again, and nobody is told until then |
| `Seats::withdraw()` | Passenger | Takes the request back, or gives the seats back |

A request holds no seat. When a driver accepts, the seats are counted under the lock of the event: a seat is never
given twice, and a person never has seats in two rides in the same direction. Their other requests in that direction
are deleted. A passenger has 10 requests at most without an answer at an event.

A refusal is an `InputRefused`, whose `refusal` names the rule and its translation. What a member may not see is a
`NotFound`, the same as what does not exist.

## The costs

A ride costs at most its kilometres at `cost_sharing.rate_per_km`, divided among everyone in the car: the driver keeps a
share as large as that of each seat. For 140 km at 0.54 and 3 seats, that is 75.60 for four people, so 18.90 per seat at
most. The ceiling counts every seat offered, taken or not: a full car never asks for more than the rate allows.

`CostSharing::ceilingPerSeat()` gives that amount. The kilometres are those the driver declares; nothing checks them.
The amounts are indicative: the passengers settle with the driver, and the bundle takes no payment.

## The search

`CarpoolBoard::search()` gives the rides still to leave with enough seats, by page, the first to leave first. With an
area, the nearest come first: those whose area holds the words typed, then the others by distance when a `geocoder` is
configured, then those whose place is unknown.

The geocoder receives the area typed by the driver, by the person who waits and by the person who searches. Choose one
your privacy policy names. When it does not answer, the area keeps its name only.
