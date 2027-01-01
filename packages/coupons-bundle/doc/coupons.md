# Coupons

## Offers

An offer is the discount, kept apart from the codes that give it. Its identifier holds up to 64 lowercase letters,
digits, `_`, `.` or `-`, and an offer never changes once defined: another discount is another offer.

| Offer | What it gives |
|---|---|
| `Offer::percentage('members', 15, ['membership'])` | 15 % off the items it covers, rounded down to the cent |
| `Offer::amount('five-off', $fiveDollars, ['donation'])` | A fixed amount off the items it covers, never more than they add up to, in its currency only |
| `Offer::unlock('sponsors', ['ticket:sponsor'])` | No discount: the references of the hidden items the codes unlock, which the application then shows |

The **scopes** of an offer name the items it covers, by the application's references: `ticket` covers `ticket` and
every `ticket:…`, `membership:family` covers `membership:family` and what follows its colon; no scope covers every
item. A reference holds up to 128 lowercase letters, digits, `_`, `.`, `:` or `-`.

```php
$coupons->define(Offer::percentage('members', 15, ['membership', 'ticket']));
```

## Codes and their terms

A code holds 4 to 32 uppercase letters and digits. What a person types is read leniently: lowercase, spaces, tabs and
hyphens are accepted and dropped, so that `spring-26`, `SPRING 26` and `SPRING26` find the same coupon.
`Code::grouped()` writes it back in groups, `SPRI-NG26`, easier to read aloud.

```php
$coupons->create('BENEVOLES-2026', 'members', new Terms(
    maxUses: 50,                                   // purchases, all customers together
    customer: null,                                // or the stable identifier of the only customer allowed
    firstPurchaseOnly: false,
    startsAt: new DateTimeImmutable('2026-12-01'),
    endsAt: new DateTimeImmutable('2027-01-01'),   // excluded
    budget: Money::of(50_000, Currency::of('CAD')),// discount, all uses together
    label: 'Volunteers',
    oncePerCustomer: true,                         // each customer once
));
```

A code **once per customer** stays public — printed on a flyer, posted on a page — but each customer uses it once. A
guest cannot be told from another one, so the code asks them to sign in. A use given back by `release()` lets the
customer use the code again.

A code is never taken twice, even once withdrawn: `Coupons::archive()` makes it refuse every purchase and keeps it, so
that an old flyer never gives a new offer.

## The check

While the customer pays, `Coupons::check()` says what a code gives the purchase. The purchase names its items, in one
currency, who pays — `null` for a guest — and whether it is their first purchase, which the application knows:

```php
$purchase = new Purchase(Currency::of('CAD'), [
    new Item('ticket:gala', Money::of(8_000, Currency::of('CAD'))),
    new Item('donation', Money::of(2_000, Currency::of('CAD'))),
], customer: $customerId, firstPurchase: false);

$result = $coupons->check($typed, $purchase);

if ($result instanceof Refusal) {
    $message = $translator->trans($result->translationKey(), [], 'phil_coupons');
} else {
    // $result->discount, $result->unlocks, $result->coupon, $result->offer
}
```

The terms are checked first, in this order, then the uses of the customer, then the offer:

| Refusal | When |
|---|---|
| `Unknown` | No coupon has the code, or the text typed cannot be one |
| `Archived` | The coupon was withdrawn |
| `NotYetValid` | Before `startsAt` |
| `Expired` | From `endsAt` on |
| `Exhausted` | `maxUses` purchases used it |
| `OtherCustomer` | It was given to another customer, or the purchase has none |
| `SignInRequired` | It is once per customer, and the purchase has no customer |
| `FirstPurchaseOnly` | It is for a first purchase only |
| `AlreadyUsed` | It is once per customer, and the customer used it already |
| `NotApplicable` | The offer covers nothing in the purchase, its amount or the budget is in another currency, or the offer is gone |
| `BudgetSpent` | The budget gave all its discount |

A budget caps the discount: a code with 3 dollars of budget left gives 3 dollars, whatever its offer would give.

## The uses

A use is counted **once the order is placed**, never at the check: an abandoned cart uses nothing.

```php
// once the order is placed
$redemption = $coupons->redeem($typed, $orderNumber, $purchase);   // ->discount is the discount to apply

// when the order is cancelled
$coupons->release($orderNumber);
```

`redeem()` checks the code again, then counts the use and its discount in one atomic step: one conditional `UPDATE`,
which counts nothing when the code was withdrawn, reached its limit or would go past its budget since it was checked.
A code once per customer also takes a row of its customer, whose primary key refuses a second one, even to two orders
of the same customer placed at once. It throws `CouponRefused` then, with the reason read again: `Exhausted` or
`BudgetSpent` when another order took the last use or the last of the budget in between, `AlreadyUsed` when it was
the customer's. The same order and code are counted once: a second call returns the use already counted.
`release()` gives back every use the order counted, and the code may be used again.

## Batches

```php
$batch = $batches->generate('members', 500, new CodeFormat(prefix: 'GALA', length: 8), new Terms(maxUses: 1, label: 'Gala 2026'));
```

```sh
bin/console phil:coupons:generate members 500 --prefix=GALA --length=8 --max-uses=1 --ends-at=2027-01-01T00:00:00-05:00 --label="Gala 2026" > codes.txt
```

The command writes the codes one per line on the standard output, and how many codes the format allows on the error
output. `--max-uses=0` sets no limit.

The default alphabet, `CodeFormat::DICTATION_ALPHABET`, leaves out 0 and O, 1, I and L, 2 and Z, 5 and S, 8 and B: 25
characters remain, so that 8 of them allow about 150 billion codes. `CodeFormat::capacity()` says how many, before a
print run. A batch holds 1 to 10 000 codes and never more than a hundredth of the capacity: past that, a code could be
found by trying others. Each code is drawn at random, by a cryptographically secure generator, and drawn again when it
is taken; ten draws taken in a row stop the batch.

## Links

A link such as `https://example.com/donate?coupon=SPRING-26` keeps the code in the visitor's session; the code
survives the sign-in, since Symfony moves the session's values to the new session. The checkout reads it, applies it,
then forgets it:

```php
$code = $pendingCoupon->get();      // ?Code
// ... check it against the purchase
$pendingCoupon->forget();
```

The link never checks the code: a text that cannot be one is ignored, and whether the code exists and applies is
checked at the purchase.

## Imports

Codes chosen elsewhere — printed by a partner, sold by a ticket office — come in a CSV file: a first row of column
names, then one row per code. `code` is the only column required; `max_uses`, `customer`, `first_purchase_only`,
`once_per_customer`, `starts_at`, `ends_at` and `label` set its terms, an empty cell setting no limit. A date carries
its offset, `2026-12-31T23:59:59-05:00` or `2027-01-01T04:59:59Z`; a yes or no is `1` or `0`, `true` or `false`.

```csv
code,max_uses,ends_at,label
PARTNER-A-2026,100,2027-01-01T00:00:00-05:00,Partner A
PARTNER-B-2026,50,,Partner B
```

```sh
bin/console phil:coupons:import members codes.csv --dry-run
bin/console phil:coupons:import members codes.csv --delimiter=";" --label="Import of December"
```

Every row is checked before any code is added, and one refused row adds none: the error names each refused row by its
number, the first row being 1, twenty at most. A code taken twice in the file, or already kept, is refused. An import
holds 1 to 10 000 codes. `--delimiter` takes `,`, `;` — which spreadsheets in French write — or `\t`; a byte order
mark is allowed, and the file is read in UTF-8. `--label` labels the rows without one, to find the import again.
`Application\Imports` does the same from rows the application reads itself.

## Codes sent to a list

`Distributions::distribute()` hands one code to each person of a list — the members of a club, the volunteers of an
event — and sends it to them:

```php
$distributions->distribute('volunteers-2026', 'members', $memberIds, new Terms(maxUses: 1, label: 'Volunteers'));
```

```sh
bin/console phil:coupons:send volunteers-2026 members recipients.txt --max-uses=1 --ends-at=2027-01-01T00:00:00-05:00
```

The recipients are the stable identifiers of the application's members: up to 128 letters, digits, `_`, `.`, `:` and
`-`, one per line in the command's file. Each code serves only its recipient, unless `--shared` (`personal: false`).
The command never prints the codes.

A campaign is named once, by up to 64 lowercase letters, digits, `.`, `_` and `-`, and each person's code is kept under
its name. So is whether it was sent, apart from its drawing: a campaign sent again, after a failure for instance, draws
only the missing codes and sends only those not sent yet. `--resend` (`resend: true`) sends the same codes again to
everyone. A process stopped right after a sending, before recording it, sends that one code a second time.

A campaign draws no more codes than a batch of its format may hold. Every recipient is checked before any code is
drawn.

With `phil/notifications-bundle` registered, the codes are sent as notifications of the type `phil_coupons.code`, which
the bundle declares — on the site and by email, never left to a digest — and on the channels each recipient chose. The
notification refers to the coupon by its code, which is written out when it is shown or sent, linked to
`notifications.route` with the code applied; a code withdrawn since shows no label. Its title and body are the keys
`phil_coupons.code.title` and `phil_coupons.code.body` of the `phil_notifications` domain, in English and French, with
the code as `%subject%`. The same code is notified once to the same person within the window of duplicates. Another
`sender` sends the codes the application's way.

## The next-order coupon

With `phil/commerce-bundle` installed and `next_order.offer` set, the bundle listens to `OrderPurchased`, the event of
an order paid in full: it issues the coupon for the customer's next order and, with a sender, sends it to them. The
listener runs while the payment is applied: a coupon that cannot be issued or sent is logged as a warning, and never
fails the payment. A guest's coupon is issued and not sent: the receipt shows it by calling
`NextOrderCoupons::issue()` again, which returns the coupon already issued.

```php
$coupon = $nextOrder->issue($orderNumber, $customerId);   // the same coupon at each call for this order
```

The coupon gives `next_order.offer`, once, to the same customer, for `next_order.valid_days` days. Asked again for the
same order, the issuer returns the coupon already issued, so that an application that calls it from its own listener
too never issues two. A guest's coupon, `customer: null`, may be used by anyone who holds it. Without an offer
configured, `issue()` returns `null`.
