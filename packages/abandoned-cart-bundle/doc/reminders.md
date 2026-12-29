# Reminders

A cart reminder offers the customer to come back and buy: it is a commercial electronic message under Canada's
anti-spam legislation (CASL). The library sends one only with the customer's express consent, says who sends it, and
carries a link to withdraw that consent.

## Asking for consent

Ask at checkout, or in the customer's preferences, with a box **left unticked**: consent is the customer's own act.
The request says what the reminder is for, who asks, and that the consent can be withdrawn at any time (CASL, s. 10(1)):

> Email me one reminder if I leave my cart behind. Dice Shop, 1 Main Street, Montréal. You can unsubscribe at any time.

When the box is ticked, record the consent with the wording as shown:

```php
$consents->give(EmailAddress::fromString($email), ConsentSource::Checkout, $wordingShown, $now);
```

`ReminderConsents` keeps every change, never replaces one: the history of an address is the proof to show. An address
with no record has not consented. Consent implied by a business relationship is never assumed: the Act names a
purchase or an inquiry, and a cart left behind is neither for sure. Express consent does not lapse; it holds until
withdrawn, by the preferences (`ConsentSource::Preferences`), at the customer's request made another way
(`ConsentSource::Application`), by the unsubscribe link of a reminder, or by the erasure of the person
(`ConsentSource::Erasure`).

## Watching a cart

Call `watch()` after each change of a cart whose customer gave an address:

```php
$carts->watch($cart, $email, $now, $request->getLocale());
```

The fourth argument is the language the customer chose, a locale such as `fr` or `fr_CA`, `fr-CA` read the same. It is
kept with the cart, and the reminder is written in it: Québec's Charter of the French language, as Law 96 amended it,
has a commercial document written in French, in another language only when the customer chose it. A change that gives no
language keeps the one given before; a cart watched without one is reminded in the sender's language, French for a store
in Québec.

| Situation | Result |
|---|---|
| The order is not a cart | `false`, nothing kept |
| The address has not consented | `false`, nothing kept of it |
| The cart is new to the library | `true`, watched from `$now` |
| The cart is watched, not reminded yet | `true`, its delay starts again from `$now`, the address and the language given last kept |
| The cart was reminded, or its watch ended | `false`: one reminder per cart |

An address or a language that is not one is refused with `InvalidAbandonedCart`, whose message does not quote it.

## The sweep

`sweep($now)`, which `phil:abandoned-cart:sweep` runs at the clock's time, takes the open carts left untouched for the
delay, the longest left first, 500 by default and 10 000 at most per call, under a lock of its own,
`phil_abandoned_cart.sweep`, taken from the `LockFactory` of `lock_factory`: a sweep started while another runs does
nothing and returns `SweepResult::busy()`, whose `ran` is false. The lock lasts five minutes and is renewed before each
cart, so that a sweep that died lets the next one start. For each cart, in this order:

1. A cart left longer than the window is ended as `Stale`: a reminder that late would not be about a cart in mind.
2. The order is read again: cancelled ends the watch as `Cancelled`; gone, quoted or placed as `NotACart`; without
   any line as `Emptied`.
3. The consent is read again: withdrawn since the cart was last touched, it ends the watch as
   `ConsentWithdrawn`, even when a new consent followed.
4. Otherwise the cart is marked reminded, with the hashes of two new tokens, then handed to the sender.

The cart is marked before it is sent, so that a failure or a crash never leads to a second reminder. A sender that
throws `ReminderNotSent` makes the cart count as failed; the sweep goes on with the others. The `SweepResult` lists the
carts sent, failed and ended, by order number.

| Configuration | Default | Bounds |
|---|---|---|
| `delay_minutes`: untouched for this long before the reminder | 600 (10 hours) | 30 minutes to 7 days |
| `window_days`: never reminded past this many days untouched | 7 | 1 to 30, longer than the delay |
| `reopen_hours`: how long the link reopens the cart | 48 | 1 to 168 |
| `retention_days`: how long a reminded cart is kept, its unsubscribe link working | 90 | 60 to 3 650 |

### The delays by default

The four defaults are choices of the package, made without a source that sets them, except the floor of the retention;
an application sets its own within the bounds.

| Delay | Default | Why |
|---|---|---|
| `delay_minutes` | 10 hours | Long enough for a customer who comes back on their own the same day not to be reminded, short enough for the cart to be still in mind; it starts again at each change of the cart |
| `window_days` | 7 days | Past a week untouched, a reminder is about a cart no longer in mind, and the prices or the stock may have changed |
| `reopen_hours` | 48 hours | The link opens a cart without signing in: it works long enough to be followed from the email, and expires soon after |
| `retention_days` | 90 days | CASL keeps the unsubscribe link working for 60 days after the message (s. 11(3)), the floor the package refuses to go below; a month more covers a late click |

`OrderEndListener` ends the watch at the moment of `OrderPurchased` or `OrderCancelled`, so that no reminder follows a
purchase made between two sweeps. `end()` does the same for any other reason the application has.

## Writing the reminder

The sender receives a `Reminder`: the order number, to read the lines from the `OrderRepository`; the address; the
reopen token and its expiry; the unsubscribe token and its expiry; the `SenderIdentity`; and the language kept with the
cart, `null` when the customer gave none. The message:

- is written in the language of the reminder, the sender's when it is `null`;
- names the store, gives its mailing address and a way to reach it (CASL, s. 6(2));
- carries the unsubscribe link, easy to find and to use (s. 11), and, when the sender can set them, in the
  `List-Unsubscribe` and `List-Unsubscribe-Post` headers of RFC 8058;
- carries the reopen link;
- offers no discount: a discount for leaving a cart teaches customers to leave it.

The tokens are 32 characters of URL-safe base 64, shown only in the reminder.

## The two links

`reopen($token, $now)` gives the order number of the cart to put back in the visitor's session, without signing them
in, or `null` for a token unknown or expired, a watch ended, or an order that is no longer a cart. It works more than
once until it expires, because mail filters often open a link before the customer does.

`unsubscribe($token, $now)` withdraws the address's consent at once — the Act gives ten business days at most — and
records it as `ConsentSource::Unsubscribe`, every time it is followed. It works until the reminded cart is purged, even
once the cart is bought. Route it as a POST, behind a confirmation page or as the one-click POST of RFC 8058, so that a
mail filter that opens the link does not unsubscribe. The other open carts of the address end at their sweep. A new
consent does not keep them; only a cart watched again after the withdrawal, before its sweep, is still reminded. An
ended watch does not start again.

## The purge

`purge($now)`, which `phil:abandoned-cart:purge` runs, deletes the watches no longer needed, 1 000 by default and 10 000
at most per call: those ended without a reminder, and those reminded longer ago than the retention. The ledger of
consents is kept: it is the proof. `purgeConsents($now)`, which the same command runs next within the same limit,
deletes the history of an address only once its consent was withdrawn longer ago than `consent_proof_years`, three years
by default — see [Privacy requests](privacy.md#the-erasure).
