# The booking page

The page lets a visitor choose a free start and book it, without an account and without JavaScript. Other sites may
show it in a frame. It is off until `phil_booking.page` is enabled.

## Setting it up

```yaml
# config/packages/phil_booking.yaml
phil_booking:
    page:
        types:
            consultation:
                label: Consultation
```

```yaml
# config/routes/phil_booking.yaml
phil_booking:
    resource: '@PhilBookingBundle/config/routes.php'
    prefix: /booking
```

The Flex recipe writes both files. Create the tables with your migrations, install the assets with `bin/console
assets:install`, and run two commands on a schedule: `phil:reservation:expire-holds` every few minutes, which frees the
starts whose deposit was not paid, and `phil:booking:purge` once a day, which deletes the names, addresses and notes of
old appointments.

The page is then at `/booking/consultation`. It lists the free starts of seven days on the resource's clock, up to a
year ahead. A start taken while the form was filled is refused with its reason, and what was typed stays. An appointment
moves to a time that does not overlap the one it has: those that do are not listed.

| Route | Address under the prefix |
|---|---|
| `phil_booking_page` | `/{type}` |
| `phil_booking_appointment` | `/appointment/{reservation}/{signature}` |
| `phil_booking_calendar` | `/appointment/{reservation}/{signature}/appointment.ics` |
| `phil_booking_cancel`, `phil_booking_move`, `phil_booking_pay` | `/appointment/{reservation}/{signature}/cancel`, `/move`, `/pay` |
| `phil_booking_proposal` | `/proposal/{proposal}/{signature}` |

The page extends its own small layout, or the template named by `layout`, which defines the blocks `title` and
`content`. The templates are overridden as those of any bundle, under `templates/bundles/PhilBookingBundle/`.

## In another site

Name the site in `embed_origins`; the browser shows the page in a frame there and nowhere else.

```yaml
phil_booking:
    page:
        embed_origins: ['https://example.org']
```

```html
<script src="https://booking.example.com/bundles/philbooking/embed.js" defer></script>

<phil-booking src="https://booking.example.com/booking/consultation" label="Book a consultation">
    <a href="https://booking.example.com/booking/consultation">Book a consultation</a>
</phil-booking>
```

The element makes a frame as tall as the page. The link inside stays for whoever has no JavaScript. The page starts no
session: its form is protected by the stateless CSRF check of Symfony, and the visitor is anonymous in a frame.

## After the booking

The visitor lands on the page of the appointment, whose address is signed: whoever has it can open the appointment, so
send it only to the person who booked. It gives an iCalendar file once the appointment is booked, and lets them move or
cancel as the policy allows, with an optional reason. `continue_url` adds a link to follow. The bundle sends no message:
listen to `AppointmentBooked` and `AppointmentCancelled`.

```php
use Phil\BookingBundle\Application\{GuestBookings, GuestLinks};
use Phil\BookingBundle\Domain\Event\AppointmentBooked;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

#[AsEventListener]
final readonly class SendConfirmation
{
    public function __construct(private GuestBookings $bookings, private GuestLinks $links)
    {
    }

    public function __invoke(AppointmentBooked $event): void
    {
        $guest = $this->bookings->get($event->reservationId);
        $address = $this->links->appointment($guest->reservation);
        // Send $address to $guest->email.
    }
}
```

An organiser cancels with `$bookings->cancel($reservation, byOrganiser: true)` and records an absence with
`$bookings->noShow($reservation)`. Use these for an appointment of the page rather than `Appointments`, which knows
nothing of its deposit or its package.

## Private links

A type with `private: true` opens only by a private link or a proposal. A link has an expiry and a number of uses; a
booking takes one, given back when its deposit is never paid.

```php
$link = $invitations->link('consultation', new DateTimeImmutable('+7 days'), maxUses: 1);
$address = $links->privatePage($link);

$invitations->revoke($link->id);
```

## Proposed times

Propose up to 20 starts to one person, who books one of them by a signed address. The times are not held: those taken
meanwhile are no longer listed. The proposal closes once a time is booked, when it expires, or when it is withdrawn.

```php
$proposal = $invitations->propose('consultation', [$monday, $tuesday], new DateTimeImmutable('+3 days'), minutes: 60);
$address = $links->proposal($proposal);
```

## Deposits

A type with a `deposit` is held, not booked, until the deposit is paid. The service named in `deposits` implements
`AppointmentDeposits`: `pay()` returns the address where the visitor pays, `refund()` gives the money back. Once your
payment provider confirms the payment, call `depositPaid()`; calling it again does no harm.

```php
$booked = $bookings->depositPaid($reservation);
```

If the hold expired meanwhile, the appointment is booked when its time is still free, and refunded otherwise. The use of
the private link that expired with the hold is not taken again. When the payment and a cancellation meet at the same
instant, one of the two throws Doctrine's `OptimisticLockException`: call `depositPaid()` again, whichever it was, and
the appointment ends booked and paid, or cancelled and refunded. A refund that fails during a cancellation is logged,
and the deposit stays `paid`: call `depositPaid()` again to retry it. A deposit stands in place of the fees: it is kept
past the notice and for a no-show, so a type with a deposit declares neither `late_fee` nor `no_show_fee`.

## Packages of sessions

With `phil_booking.packages: true` and `phil/commerce-stored-value-bundle`, a person pays for several sessions in
advance. Sell the package once its order is paid; the same reference never sells twice.
Of two calls at the same instant, the second fails on the unique reference: made again, it returns the package.

```php
use Phil\BookingBundle\Application\SessionPackages;
use Phil\Money\{Currency, Money};

$package = $packages->sell($user->id(), 10, Money::of(6000, Currency::of('CAD')), ['consultation'], reference: 'order-1042-1');
$packages->left($package); // 10
```

The page offers the packages of the person signed in, whom the service named in `holder`, an implementation of
`CurrentHolder`, identifies. A session is given back when the appointment is cancelled on time or by the organiser.

## Questions

With `phil/forms-bundle`, `form` names the form whose questions are asked with the name and the address. The answers are
kept by that bundle, and withdrawn if the booking fails. The proof of work of `phil/spam-protection-bundle` is not asked
here, since the page works without a script: the limit by network and the CSRF token protect the questions as they do
the rest of the form. While that form is closed, the type is not booked on the page.

## Privacy and limits

The bundle keeps the name, address and note of each appointment until `retention_days` after its end. With
`phil/privacy-bundle`, they join the export and the erasure of a person's data, asked by the identifier of `holder` or,
for a visitor who was not signed in, by the address. The packages stay. The identifier on the reservation is
`phil/reservation-bundle`'s to export and to erase, from its 0.3.0-alpha: whichever of the two bundles runs first, the
appointments of the identifier are deleted. With `phil_booking.analytics_site`, cancellations are counted in
`phil/analytics-bundle` as the event `appointment_cancelled`, with the dimensions `reason`, `type` and `by`, which the
site declares; nothing of the person is sent.

A network books at most 10 times in 10 minutes by default. The addresses are signed with keys derived from `secret`:
changing it closes every address given out.
