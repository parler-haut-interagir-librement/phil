# Integrations

## Deposits

Without `deposit_holder`, the staff writes down the deposit received — the number of an envelope, of a cheque — and gives
it back by hand. With one, a second form holds the amount with your payment provider:

```php
final readonly class ProviderDeposits implements DepositHolder
{
    public function hold(Rental $rental, Money $amount): string
    {
        // Authorizes the amount without taking it, and gives the reference of the authorization.
    }

    public function charge(Rental $rental, string $reference, Money $amount): void
    {
        // Takes this part of the authorization; the rest goes back to the renter.
    }

    public function release(Rental $rental, string $reference): void
    {
        // Cancels the whole authorization.
    }
}
```

`charge()` and `release()` may be called twice with the same reference, after a failure: give the provider an idempotency
key. The reference of a deposit written down by hand comes to them too.

## Rooms and their accessories

With `phil/reservation-bundle`, a room can come with equipment. Say which:

```php
$catalog->attach('studio', [new Accessory('camera', 2), new Accessory('tripod', 1, required: false)]);
```

Then reserve both, or none:

```php
$reservation = $roomRentals->hold('studio', $start, $end, 'card-1042', ['tripod']);
```

The accessories are confirmed and cancelled with the reservation. Move both with `RoomRentals::reschedule()`: moved by
`Reservations::reschedule()`, the room moves alone. When a room ends up without its accessories — its hold expired and
someone took them —, `AccessoriesMissing` is dispatched and a warning is logged; the reservation stands.
