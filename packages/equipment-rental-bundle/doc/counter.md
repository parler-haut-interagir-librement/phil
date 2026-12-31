# Counter

Every page works without JavaScript and with a keyboard. A `GET` changes nothing; each gesture is a form with its token,
then a redirection. A gesture refused shows its page again with the reasons, in the language of the page.

| Address | Role | What it is for |
|---|---|---|
| `/counter` | counter | The rentals leaving in the next 24 hours, those late, those to settle |
| `/rentals` | counter | The rentals of a state |
| `/rentals/new` | counter | A new rental, booked or only held |
| `/rentals/{id}` | counter | A rental, and the gestures its state allows |
| `/rentals/{id}/hand-over` | counter | The pieces leave |
| `/rentals/{id}/take-back` | counter | The pieces come back |
| `/equipment/{id}/calendar` | counter | A month of an equipment, day by day |
| `/equipment`, `/new-equipment`, `/equipment/{id}` | admin | The equipment, its conditions, its pieces set aside |
| `/kits`, `/new-kit`, `/kits/{id}` | admin | The kits |
| `/my-rentals` | the person signed in | Their own rentals, to read only |

## A new rental

Choose equipment or kits, two dates and the renter. When a piece is taken, the page says which and gives the next free
time of the same length, up to 90 days ahead; a button puts it in the form. The lists show the first 1,000 equipments
and the first 1,000 kits, by name.

## The handover

Leave the pieces empty to take those the list proposes, or type the codes of their labels. When pieces are still in
their turnaround, the page says until when, and they leave only once the box "Hand over anyway" is ticked. The deposit,
when there is one, is held or written down first.

## The return

Each item still out has its numbers: in good condition, damaged, lost. All are in good condition at first; those left at
zero stay out. The same form sent twice counts once. The pieces damaged are set aside until someone lowers that number
on the page of the equipment. A note says what is wrong; photos come in a later version.

An item goes back to its home, or to the container whose identifier is typed.

## The settlement

The late fee and the damages are taken from the deposit, and the rest is given back. What the deposit does not cover is
shown as still to be paid: the bundle does not collect it.
