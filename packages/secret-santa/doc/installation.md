# Installation

```sh
composer require phil/secret-santa
```

The package needs PHP 8.5 or later and nothing else.

## A first draw

The application keeps the people — names, addresses, wish lists — under its own identifiers; the library sees only
those identifiers, from 1 to 255 bytes of UTF-8 without control characters. Two people with the same first name never
collide, since the application gives them two identifiers.

```php
use Phil\SecretSanta\Constraints;
use Phil\SecretSanta\CyclePolicy;
use Phil\SecretSanta\Drawer;

$rules = Constraints::none()
    ->keepApartAll($store->households($exchangeId))   // each household in one rule
    ->forbid('member-12', 'member-40');               // one direction only

$draw = new Drawer()->draw($store->participantIds($exchangeId), $rules, CyclePolicy::PreferSingleCycle);

foreach ($draw->pairs() as $pair) {
    $notifier->tellGiver($pair->giver, $pair->receiver);   // each giver learns one name
}
```

`Drawer::draw()` throws `Exception\NoValidDraw` when the rules leave no draw; its `participant` property names the
person to look at when one person is the cause. [Drawing](drawing.md) says how a draw is found.

`Drawer`, `Repairer` and `JsonCodec` keep no state between two calls: one instance of each serves every request of a
long-running worker. `Constraints` and `Draw` are values; every method of `Constraints` gives new rules.

## After the draw

When someone drops out or joins late, mend the draw instead of drawing again, and tell only the givers the repair
names:

```php
use Phil\SecretSanta\Repairer;

$repair = new Repairer()->withdraw($draw, 'member-7', $rules);

foreach ($repair->changedGivers as $giver) {
    $notifier->tellGiver($giver, $repair->draw->receiverOf($giver));
}
```

[Repairs](repairs.md) says what each repair changes; [verifiable draws](verifiable-draws.md) say how participants can
check that the organizer drew once.
