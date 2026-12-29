# Stored value

Two instruments hold value in one currency: a **gift card**, known by its code, to whoever holds it, and a customer's
**store credit**, known by the customer. Their balances move only through movements, and never go below zero.

## Gift cards

### Selling one

A gift card is a sellable of the core, type `gift_card`, whose identifier is its value:

```php
$orderModifier->add($order, GiftCardSellables::reference(Money::of(5_000, Currency::of('CAD'))), 1);
```

The line reads `Gift card CAD 50.00`, costs its value, and takes the configured tax category. A value above
`max_value` is not sold. Once the money of the placed order came in, the application issues its cards:

```php
$giftCardCodes->send($giftCards->issueFor($order, $clock->now()), GiftCardRecipient::buyer($email, $name), 'fr_CA');
```

One card per unit, at the face value of the line, whatever promotion lowered its price. **Only the money collected
counts**: `issueFor()` throws `StoredValueRefused`, with the amount missing, until the completed payments, less what was
refunded, cover the order. A payment started, only authorized, declared offline and not received, or disputed issues no
card; a pay-later or on-account payment counts once completed. Call `issueFor()` once the notification of the processor
is applied, never from the page the buyer returns to. A dispute opened after the cards were issued makes the call
throw too, and the cards stay active: `voidFor()` voids them. **Issuing twice changes nothing**,
even from two servers at the same moment — see [Value created once](#value-created-once). The code is known only at
that moment; afterwards the module keeps its hash and its last four characters, so the code is sent then — see
[Sending the code by email](#sending-the-code-by-email).

`issueFor()` returns a `GiftCardIssuance`: going through it goes through the cards issued by this call, each with its
code; its `issued` property lists them, and its `cards` property lists every card of the order, issued now or before.

### Cancelling an order that sold cards

```php
$order->cancel($clock->now());
$giftCards->voidFor($order->number, $clock->now(), 'Order cancelled');   // before refunding its payments
```

`voidFor()` voids the order's cards still active and returns them; each loses what it held, in a `Voided` movement.
What a card already spent is gone: its movements tell how much, and the application deducts it from what it refunds
of the order.

**A top-up goes with the card**: value loaded since, paid for apart, is lost too, and refunding the order does not give
it back. Before voiding, read the `Loaded` movements of each card with `InstrumentRepository::movementsOf()`, and refund
what is left of them.

### Giving one, loading one, voiding one

```php
$sold = $giftCards->issue(Money::of(2_500, Currency::of('CAD')), $clock->now());                  // paid at the counter
$given = $giftCards->give(Money::of(1_000, Currency::of('CAD')), $clock->now(), $clock->now()->modify('+90 days'));
$giftCards->load('7KQ2-M9XA-3TFD-W8HC', Money::of(1_000, Currency::of('CAD')), $clock->now(), 'Top-up');
$giftCards->void('7KQ2-M9XA-3TFD-W8HC', $clock->now(), 'Reported stolen');
```

A voided card loses what it held and is used no more.

### Batches

`GiftCardBatches` issues up to 1,000 cards of the same value at once, under a label — the cards of a promotion handed
out at a fair, those a company buys for its staff —, and finds them again by it, to list them or to void at once those
still active:

```php
$issued = $batches->issue('Fair 2026', 200, Money::of(1_000, Currency::of('CAD')), $clock->now(), $clock->now()->modify('+90 days'), GiftCardOrigin::Given);

foreach ($issued as $card) {
    $pdfs[] = $printer->render($card);                                   // each code, known only now
}

$batches->batch('Fair 2026');                                            // GiftCardBatch: label, issuedAt, cardCount
$batches->cards('Fair 2026');                                            // whatever their state, oldest first
$batches->void('Fair 2026', $clock->now(), 'Promotion over');            // the cards voided now
```

A batch is paid for unless said given, and its cards follow the rules of [Given or paid](#given-or-paid). A label is 1
to 64 characters, without surrounding spaces, and **names one batch**: the store keeps it unique, in the table of
batches, beside the moment of the batch and its number of cards. A second batch under a label already taken is refused
with `StoredValueRefused`, and issues nothing, whether it comes in the same unit of work or from another request at the
same moment. MySQL and MariaDB compare labels under the collation of the table: with their defaults, labels that
differ only by case or accents are the same label.

`issue()` stores the batch and its cards at once, all or none, as `issueFor()` stores an order's: in a transaction of
its own, or nested in the caller's, which a refusal leaves usable. The codes can be printed or sent as soon as it
returns. `void()` refuses a label no batch carries, and leaves the cards already voided as they are; its movements are
flushed by the application.

### Given or paid

Every card knows where its value comes from, in `Instrument::$origin`:

| Origin | How it is issued | Expiry |
|---|---|---|
| `GiftCardOrigin::Given` | `give()`, or `issue(..., origin: GiftCardOrigin::Given)`: a promotion, a gesture, a prize | Allowed |
| `GiftCardOrigin::Paid` | `issue()`, and `issueFor()` for the cards an order sold | **Refused**, unless the card is marked for a specific service |

A paid card for a specific service — a meal, a show, a treatment — is issued with `specificService: true`, and may
then carry an expiry:

```php
$giftCards->issue(Money::of(9_000, Currency::of('CAD')), $clock->now(), $clock->now()->modify('+1 year'), specificService: true);
```

A paid card given an expiry without being for a specific service is refused with `InvalidValue`. A store credit has no
origin.

**These rules are the bundle's safe default, not legal advice: each shop checks the law that applies where it sells**
before it gives any card an expiry — consumer protection laws differ by country, province and state, and some refuse
an expiry even on a card given for free or for a specific service. The bundle never sets an expiry on its own.

### Printing one

`GiftCardPdf` prints a card just issued on one page the size of a payment card (ID-1, 85.6 by 53.98 mm), with the
native PDF writer of `phil/paged-media`: the shop's name, the value and its currency, the code, and below them that the
card is for a specific service and when it expires, when it does. The code is known only while the card is just
issued, so the card is printed then:

```php
use Phil\CommerceStoredValueBundle\Infrastructure\Pdf\GiftCardPdf;

$printer = new GiftCardPdf('The Shop');
$pdf = $printer->render($giftCards->issue(Money::of(5_000, Currency::of('CAD')), $clock->now()));
```

The labels are English by default — `gift_card`, `valid_until` (with `%s` for the date) and `specific_service` —; an
application printing in another language passes its own. Helvetica prints the Western languages; a shop whose name
needs any other script passes a TrueType font and its bold. A shop name too long for the card is cut at the last word
that fits.

### Sending the code by email

`GiftCardCodes::send()` sends the code of each card issued now, one email per card, to the buyer, who hands it on, or
to the person the card is for, told who sends it and what they wrote:

```php
use Phil\CommerceStoredValueBundle\Application\GiftCardRecipient;

$issuance = $giftCards->issueFor($order, $clock->now());

$giftCardCodes->send($issuance, GiftCardRecipient::buyer('ada@example.com', 'Ada'), 'en');
// or
$giftCardCodes->send($issuance, GiftCardRecipient::giftee('grace@example.com', 'Grace', 'Ada', 'Happy birthday!'), 'fr_CA');
```

It returns how many codes it sent: none for an issuance that issued no card, whose codes were sent the first time.
A single newly issued card — sold at the counter, given — is sent the same way, `send($issued, …)`.

| `GiftCardRecipient` | Holds |
|---|---|
| `email` | The address the code goes to, up to 254 characters, without spaces or line breaks |
| `name` | The recipient's name, up to 255 characters on one line, or `null` |
| `isBuyer` | Whether it is the buyer, from `buyer()`, or the person the card is for, from `giftee()` |
| `from` | For `giftee()`, the buyer's name as the email shows it, up to 255 characters on one line, or `null` |
| `message` | For `giftee()`, the buyer's message, up to 1,000 characters, line breaks allowed, or `null` |

With `code_mail` enabled, the module sends the codes through Symfony Mailer:

```yaml
phil_commerce_stored_value:
    code_mail:
        enabled: true
        from: 'shop@example.com'   # required
        from_name: 'Le Gnome'      # optional
        shop: 'Le Gnome'           # required: the name the emails give the shop
        secret: '%kernel.secret%'  # the default: what the codes are sealed with until sent
```

The email is in French for a locale starting with `fr`, in English otherwise: the greeting, who sends the card, the
message, the value, the code, the expiry of a card that has one, and a reminder that whoever has the code can spend
the card. It has a plain-text part and an HTML part saying the same, without image, link or tracking.

**The code is worth money: it waits sealed.** The email leaves `MailerGiftCardCodeSender` with the code sealed, in its
parts and in the header `X-Phil-Gift-Card-Code`: XChaCha20-Poly1305 under a key derived from `secret`, bound to the
address the email goes to, `pcsv.v1.xchacha20poly1305.<base64url>`. When the application routes `SendEmailMessage` to
an asynchronous Messenger transport, the queued message, its retries and its failure transport hold the sealed code
only. `GiftCardCodeUnsealer`, a listener of the Mailer's `MessageEvent`, opens it in the transport that sends the
email, before the listeners that sign or encrypt it, and removes the header.

- A code that does not open — another `secret`, an email moved to another recipient, an altered value — fails the send
  with an `UnexpectedValueException`: Messenger retries it, then keeps it, sealed, in its failure transport. Changing
  `secret` while emails are queued leaves them there; restore the former secret to send them.
- The listener runs on the event dispatcher FrameworkBundle gives the Mailer's transports. A transport built without
  that dispatcher would send the sealed value: send these emails through the application's Mailer only.

An application with templates of its own implements `Application\Contract\GiftCardCodeSender` instead, and declares
`GiftCardCodes` with it; it never logs the code, and seals it with `GiftCardCodeSeal` if its emails are queued.

### Codes

Sixteen characters of Crockford's Base32 — no I, L, O or U —, in four groups. Reading forgives what a person types:
lowercase, spaces, hyphens, and I, L and O read as 1, 1 and 0. Eighty bits of chance put guessing out of reach **as
long as the application limits how often a code may be tried**, on the balance page as at the checkout.

## Store credit

```php
$storeCredits->grant('customer-42', Money::of(1_500, Currency::of('CAD')), $clock->now(), 'Return of A-0042', 'A-0042');
$storeCredits->balance('customer-42', Currency::of('CAD'));
```

One balance per customer and currency, opened the first time credit is granted. A customer is named by whatever the
application uses — an account, a tenant, an email.

### Personal data

With `phil/privacy-bundle` 0.6.4 or later installed, a customer's store credit is part of their access and erasure
requests, under the module `commerce.store_credit`:

- **The export** gives each balance, when it was opened, whether it is active, and its movements.
- **The erasure** replaces the customer by a random pseudonym, the same in every currency, and clears the notes of the
  movements, and the order number of a return without a receipt, which named the customer. The balance stays in the
  accounts, and nobody can spend it any more. A refund of an order paid with it still comes back to it.

Tell the customer what is left before the erasure: it cannot be given back to them afterwards. The credit is found when
its holder is the identifier your data requests use; an application that names holders otherwise, by an email address
say, writes its own exporter and eraser.

A gift card has no holder: the module keeps the hash of its code and never who has it. The notes written on a card are
not cleared: name nobody in them.

## Paying with stored value

```php
$payment = $storedValuePayments->payWithGiftCard($order, '7KQ2-M9XA-3TFD-W8HC', $clock->now());
$payment = $storedValuePayments->payWithStoreCredit($order, 'customer-42', $clock->now(), Money::of(1_000, Currency::of('CAD')));
```

Each call is one payment of the core, method `gift_card` or `store_credit`: created, the value spent, and the payment
completed in the same transaction. Without an amount, it pays as much of what is left as the instrument holds; the
rest is paid by another method, for a split payment. A voided or expired instrument, one with nothing left, and more
than the instrument holds are all refused before the payment exists, so that a refusal leaves no payment behind.
Several payments fit in one transaction: the core counts those not committed yet.

The payment that completes the order announces it, as a processor's does: the core dispatches `OrderPurchased` once, and
what listens to it — courses, downloads, a wish list — follows an order paid with stored value alone.

## Refunds

The core's `Payments::refund()` reaches `StoredValueGateway`, which gives the amount back to the instrument it was spent
from and records the refund at once, under its idempotency key: a refund asked again under the same key gives nothing
more. Refunding to store credit what was paid otherwise is a return's affair: `StoreCredits::grant()`.

A gift card voided or expired since it paid takes no value back. The refund then becomes the store credit of the
order's customer, a `Restored` movement on that credit — opened if need be. The module knows a card by its code, not
by its holder: the application names the customer by implementing `Application\Port\StoreCreditHolders`, which the
gateway receives by autowiring.

```php
final class OrderCustomers implements StoreCreditHolders
{
    public function holderOf(string $orderNumber): ?string
    {
        return $this->orders->customerOf($orderNumber);   // whatever the application keeps
    }
}
```

Without that service, or for an order whose customer is unknown, such a refund throws `StoredValueRefused`, as does a
refund to a store credit voided since; the application refunds by another means.

## Value created once

A gift card issued twice for one order, or credit granted twice for one return, is value given away. The module keeps
both from happening, in the database rather than in memory, so that the guarantee holds across processes and servers.

### Issuing the cards of an order

`issueFor()` stores the cards it issues at once, all or none, in a transaction of their own — or in a savepoint of the
caller's transaction when one is open. Each card's `Issued` movement carries its rank among the order's cards, from 0,
in the order of the lines; a unique constraint on the order number, the kind of movement and that rank refuses a second
card at the same rank.

Two requests issuing the cards of the same order at the same moment — a payment notification and its replay, two
workers taking the same message — both count the cards already issued, both find none, and both try to store them.
The database keeps the first; the second is refused, stores nothing, and returns the cards of the first in
`GiftCardIssuance::$cards`, with nothing in `issued`: it has no code to send, and sends none.

```php
$issuance = $giftCards->issueFor($order, $clock->now());

foreach ($issuance as $issued) {          // nothing when another request issued them first
    $mailer->send(/* $issued->code->toString() */);
}

$issuance->cards;                         // every card of the order, whoever issued it
```

The refusal does not reach the application's entity manager: the cards are stored by an entity manager of their own on
the same connection, so what the application holds stays managed, and its own flush goes on. The cards returned are
the ones the application's entity manager reads.

A card issued at the counter with `issue($value, $at, null, $orderNumber)` carries no rank and is not bound by the
constraint; it still counts among the cards of the order that `issueFor()` finds already issued.

### An idempotency key on a load or a grant

`GiftCards::load()` and `StoreCredits::grant()` take an optional idempotency key, their last argument:

```php
$giftCards->load($code, Money::of(1_000, Currency::of('CAD')), $clock->now(), 'Top-up', idempotencyKey: $messageId);
$storeCredits->grant('customer-42', Money::of(1_500, Currency::of('CAD')), $clock->now(), 'Return of A-0042', 'A-0042', idempotencyKey: 'return:'.$returnId);
```

Asked again with the same key on the same instrument, the operation adds nothing: `load()` returns the card as it is,
`grant()` returns the movement first recorded. Another key, or no key, records another movement. The same amount is
expected: a key replayed with another amount is a mistake, refused with `InvalidValue`. A key is 1 to 128 characters,
without surrounding spaces, and is kept on the movement; a unique constraint on the instrument and the key refuses a
second movement with the same key, so that two requests with the same key at the same moment record one movement —
the flush of the second throws Doctrine's `UniqueConstraintViolationException`, or `OptimisticLockException` when the
instrument's version moved first, and its retry finds the movement.

The key is the operation's, chosen so that a retry of the same operation carries the same key: the identifier of the
return that grants the credit, of the purchase that loads the card, of the message that asks for it.

### Replaying a Messenger message

A message handled twice — retried after a failure, delivered twice by the transport, or replayed by whoever can write
to the transport — runs its handler twice. Signing a message proves who sent it, not that it is new: a replayed
message carries a valid signature. The handler is made safe to run again instead:

```php
#[AsMessageHandler]
final readonly class GrantReturnCreditHandler
{
    public function __invoke(GrantReturnCredit $message): void
    {
        $return = $this->returns->get($message->returnId);   // the message carries identifiers only

        $this->storeCredits->grant($return->customer, $return->credit, $this->clock->now(), null, $return->orderNumber, idempotencyKey: 'return:'.$message->returnId);
    }
}
```

A handler issuing the cards of an order needs no key: `issueFor()` is idempotent by the order itself. It throws
`StoredValueRefused` while the money has not come in: dispatch the message once the payment is completed.

## The value held at a moment

A card sold or a credit granted is owed until spent: the accounts carry it as a liability. `StoredValueLiability`
reads it at any moment, per currency:

```php
foreach ($storedValueLiability->at(new DateTimeImmutable('2026-11-30 23:59:59 America/Toronto')) as $line) {
    // CAD gift_card paid: $line->outstanding, $line->expired, $line->instruments
}
```

| `LiabilityLine` | Holds |
|---|---|
| `currency`, `kind`, `origin` | The currency, the kind of instrument, and for a card whether it was paid or given — `null` for store credit and for cards issued before origins were kept |
| `outstanding` | The value still spendable at that moment |
| `expired` | The value left on cards past their expiry at that moment, and not voided |
| `instruments` | How many instruments hold a balance other than zero |

Each line sums the balances the movements up to that moment, included, leave: a report for the end of a past month
reads the same whenever it is run, whatever was spent or loaded since. Moments are kept in UTC: ask in any time zone. A
voided card holds nothing. The lines come by
currency, then kind, then origin. Whether value on a card past its expiry stays owed, and whether given cards count as
a liability, is the law's and the accountant's: the report shows both apart.

`Application\Contract\StoredValueLedger` reads the balances; `DoctrineStoredValueRepository` implements it with one
query grouped by instrument.

## Movements

Every change is a movement: issued, loaded, granted, redeemed, restored, voided — its amount, positive when added, the
balance it left, the order and the payment it concerns, a note. Movements are never changed nor removed, except
for the note, cleared when the customer is erased, and the order number of a return without a receipt, cleared with it;
`InstrumentRepository::movementsOf()` lists an instrument's.
