# Privacy

Where someone lives, when they are away and with whom they travel are personal. The bundle asks for what a ride needs,
shows each reader their part, and deletes everything after the event with [the purge](#the-purge-after-the-event).

## Who reads what

| | Participant | Passenger accepted | Driver | Team |
|---|---|---|---|---|
| Area, departure, seats, costs, name of the driver | Yes | Yes | Yes | Yes |
| Meeting point | No | Yes | Yes | No |
| Who asks for a seat, who is accepted | No | No, only how many seats are taken | Yes | No |
| Who waits for a ride | No | No | No, only how many in the same direction | Yes |

The coordinates of an area, when a geocoder finds them, are rounded to two decimals, about a kilometre, before they are
kept. They are never shown: only a distance in whole kilometres is.

No need is asked for. A driver ticks what the car offers — a child seat, room for a folded wheelchair —, and a passenger
reads it: a need may reveal a health condition, and nobody has to declare one to find a ride.

The meeting point is stored as it is typed, without encryption. The pages go with `Cache-Control: private, no-store`
and `X-Robots-Tag: noindex`.

## Members who blocked each other

With `phil/user-blocks-bundle`, someone does not see the rides driven by a member they blocked or who blocked them, nor
those where such a member has a seat. Asking for one is refused as if the ride did not exist, and nothing says a block
exists. A driver cannot accept someone kept apart from a person already in the car, themselves included; the page does
not say why. An acceptance made before the block stays: the driver takes the seats back, or the passenger gives them
back.

Members are then named by a stable identifier, never by an email address: `phil/user-blocks` refuses one, and so does
`phil/notifications-bundle`, which takes ASCII letters, digits, `_`, `.`, `:` and `-` only. When the user identifier of
your application is an address, write a [`MemberIdentity`](extension-points.md#the-ports).

## The purge after the event

`CarpoolEvents::purgeEnded()` deletes, for every event that ended `purge.after_days` days ago or more — 14 by default —,
the event, its rides, their requests and its waiting list. Three ways run it:

- the schedule `phil_carpool`, which the Flex recipe turns on with `purge.schedule.enabled`, run every day by a worker,
  `messenger:consume scheduler_phil_carpool`;
- the message `PurgeEndedEvents`, sent by the application;
- the command `phil:carpool:purge`, from a cron job.

**Without a worker on the schedule, nothing is deleted**: keep it running, or choose another way. `CarpoolEvents::remove()` deletes the carpool of one event at once.

## Export and erasure

With `phil/privacy-bundle`, `CarpoolPrivacy` answers as the module `carpool`. The data subject is the member, by the
identifier the carpool knows.

- The export gives the rides they offered, the seats they asked for and where they wait. It names no other member, nor
  the meeting point of someone else's ride.
- The erasure cancels their rides, gives back their seats and takes them off the waiting lists. The people who counted
  on them are told, as for any cancellation. Running it again finds nothing more.
