# The waiting list

Someone who finds no ride may ask to be on the list the team of the event reads. Nobody is put on it without asking:
`WaitingList::join()` is called for the member who chose it, and the page says who will read what they give.

| Kept | Who reads it |
|---|---|
| Who waits, since when | The person and the team |
| The direction | The person and the team |
| The area: a neighbourhood, a town | The person and the team |
| How many seats | The person and the team |

The other participants never see the list. A driver reads one number on the page of their ride: how many people wait in
its direction, without a name or an area. The list holds 1,000 people at most per event, each once per
direction; joining again changes the area and the seats.

## Proposing a place

1. The team chooses a ride with enough seats: `WaitingList::propose()`. The page lists the nearest first.
2. The person confirms, on the page of the ride or with `Seats::ask()`, or turns the proposal down with
   `Seats::withdraw()`. Until then, the driver sees nothing.
3. The driver accepts or declines, as for any request.

When the team cannot propose a ride to someone, the message does not say why: a request already made, a refusal of the
driver and a block between two members all read the same.

## Leaving the list

`WaitingList::leave()` takes the person off, with the proposals they have not answered. A driver who accepts them, in the
ride proposed or in another, takes them off by itself, for that direction only.

Someone who loses their seat later is not put back on the list: they choose to join again.
