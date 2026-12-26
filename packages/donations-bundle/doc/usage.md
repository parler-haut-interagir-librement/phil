# Usage

## Funds

The funds come from the configuration ([configuration.md](configuration.md)) through `FundRepository`. A `Fund` holds
its bounds in its one currency, the amounts it suggests, whether it takes monthly gifts, its `TipPolicy` and its
`FundingGoal`, if any.

```php
$fund = $funds->find('general');

$fund->suggested;                        // list<Money>, rising
$fund->accepts(Money::ofDecimal('25', $fund->currency));
$fund->tips->suggestionsFor($amount);    // [0, 5 %, 10 %...]: zero first, never preselected
```

## Gifts in the cart

A gift is a line of `phil/commerce-bundle`. Its sellable type is `donation`, and its identifier names the fund and the
frequency, as `DonationLine` writes it:

| Identifier | Line |
|---|---|
| `<fund>:one_time` | A one-time gift |
| `<fund>:monthly` | The first gift of a monthly pledge |
| `<fund>:monthly:<pledge>` | A later charge of the pledge, `DonationLine::renewal()` |

The line sells at zero. The donor's choices are its options, checked by commerce before the line is added:

| Option | Kind | Value |
|---|---|---|
| `amount` | Amount, required | Minor units within the fund's bounds; a later charge takes the pledge's amount only |
| `tribute` | Choice | `honour` or `memory` |
| `tribute_name` | Text | The name the gift is made in, up to 120 characters, without `/` nor `@` |
| `tribute_notify` | Text | The address to tell of it, up to 254 characters |
| `message` | Text | A message, up to 280 characters |
| `message_visibility` | Choice | `private`, the default, or `public` |
| `anonymous` | Choice | `yes` to keep the donor's name off every public list |

No text takes a control character. A tip to the platform is a line of its own, of type `donation_tip`, its identifier
the fund's, its `amount` from one minor unit to the fund's maximum; add it only when the donor chose a tip above zero.

```php
use Phil\CommerceBundle\Domain\ValueObject\{LineConfiguration, OptionValue, SellableReference};
use Phil\DonationsBundle\Domain\Donation\DonationLine;
use Phil\DonationsBundle\Domain\Frequency;

$line = DonationLine::of('general', Frequency::OneTime);

$modifier->add($cart, SellableReference::of(DonationLine::TYPE, $line->id()), 1, $context, LineConfiguration::of([
    'amount' => OptionValue::chosen('5000'),
    'tribute' => OptionValue::chosen('memory'),
    'tribute_name' => OptionValue::chosen('Jeanne Lévesque'),
    'tribute_notify' => OptionValue::chosen('famille@example.org'),
]));

if ($tip->isPositive()) {
    $modifier->add($cart, SellableReference::of(DonationLine::TIP_TYPE, 'general'), 1, $context, LineConfiguration::of([
        'amount' => OptionValue::chosen((string) $tip->minorUnits),
    ]));
}
```

An unknown fund, a monthly gift to a fund that takes none, or a later charge of a pledge that is not active, is nothing
sold: commerce refuses the line. A fund closed to monthly gifts still takes the later charges of the pledges opened
before. A fund sells in its currency only; an order in another refuses the line.

## Recording

At each `OrderPurchased`, `DonationPurchases` reads the order and records each line of type `donation` as a
`Donation`, received when the order was paid, and dispatches `DonationReceived` with identifiers and the time of the
gift only:

- **the first monthly gift opens its pledge**, `Pledge::idFor()` of the order and the fund;
- **a later charge moves the pledge to its next month**;
- **recording the same order again records nothing more**;
- **a gift is recorded even when its fund closed since the cart**: the money is the donor's once paid;
- **a tribute half filled in is dropped**, or its address alone when it is not one: the gift is already paid;
- **a dot stuck between two words of the name is given a space**, `J.Robert` becoming `J. Robert`: the notice that goes
  to a third party never holds a web address a mail program would turn into a link.

At each `OrderRefunded`, `DonationRefunds` takes the refund off the order's gifts in proportion: an order refunded by a
fifth takes a fifth off each of its gifts, a tip to the platform bearing its own share. The part is counted from every
refund of the order, so an order refunded in full leaves nothing. `DonationRefunded` tells each gift touched.

What follows a gift, the thank-you, the notice and the tax receipt, is described in
[What follows a gift](follow-ups.md).

## Monthly pledges

A `Pledge` falls due on the day of the month it started, the last day of a shorter month standing in, at the time and
in the time zone of its start. `Pledges` is what a scheduled task and a donor's account page use:

```php
foreach ($pledges->due($clock->now()) as $pledge) {   // at most 500, the longest due first
    $order = $this->renewalOrder($pledge);              // a line DonationLine::renewal($pledge), its amount
    $this->chargeStoredMethod($order);                  // the application's gateway
}

$pledges->ofCustomer($customer);
$pledges->pause($id, $clock->now());
$pledges->resume($id, $clock->now());   // the months paused are skipped, never caught up
$pledges->cancel($id, $clock->now());
```

The order paid records the month: a charge made late keeps the day of the pledge, and one made early covers the month
due. A donor who chose to stay anonymous stays so for every month.

### Charged by the subscriptions

With `PhilCommerceSubscriptionBundle` registered, a new pledge is charged by a subscription of
`phil/commerce-subscription-bundle` instead: its sweep orders each month, its retries follow a failed payment, and
`Pledges::due()` no longer gives that pledge. Each month paid is recorded as a gift of the pledge.

- **The application commits**: as the services of commerce, `Pledges` leaves the subscription to the next flush of the
  entity manager. Flush after `pause()`, `resume()` and `cancel()`, and after the payment is applied.
- **Pausing or cancelling a pledge** cancels its subscription at the end of the month paid; resuming takes that back, or
  opens another subscription.
- **A subscription cancelled by the donor** ends the pledge with it; one ended by its failed payments pauses it.
- **A guest's pledge**, or one whose customer identifier is an e-mail address, stays with the application, through
  `Pledges::due()`. So do the pledges opened before the module was installed, until they are paused and resumed.
- **`phil_donations.subscriptions: false`** leaves new pledges to the application; those billed already go on.

## Goals

```php
$standing = $goals->standing('general', $clock->now(), $storedUnlocks);

$standing->raised;       // Money: the starting amount and what the goal counts
$standing->target;       // the first step not reached, or the highest once all are
$standing->nextStep;     // its identifier, null once every step is reached
$standing->percent;      // whole percent of the target, above 100 past it
$standing->barWidth;     // 0 to 10000, logarithmic below 30 %, then linear
$standing->remaining;    // what is still to raise
$standing->progress;     // the phil/milestones progress, with the unlocks given
$standing->forMessage(); // ['raised' => '1500.00', 'target' => '5000.00', ..., 'percent' => 30]
```

| Basis | What the goal counts besides its starting amount |
|---|---|
| `balance` | Every gift to the fund, net of refunds |
| `annual_budget` | The one-time gifts of the last twelve months, net of refunds, and twelve times each active pledge |

A monthly gift counts in an annual budget as its pledge's year, never as the months already charged. To announce a
step reached, advance the milestones of `FundingGoal::$milestones` with the raised amount and store the unlocks, as
`phil/milestones` describes.
