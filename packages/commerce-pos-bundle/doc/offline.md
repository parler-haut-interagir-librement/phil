# Offline sales

The main register — the tablet at the counter — keeps selling when it loses its connection; a mobile register waits
for the network instead ([devices.md](devices.md)). The main register's screen gives each sale an id, and the
module's Stimulus controller keeps the sales in the browser's IndexedDB until the server takes them.

## In the browser

```html
<div data-controller="phil--commerce-pos-bundle--offline-queue"
     data-phil--commerce-pos-bundle--offline-queue-url-value="/register/offline-sales"
     data-action="pos:sale->phil--commerce-pos-bundle--offline-queue#sell">
    Waiting: <span data-phil--commerce-pos-bundle--offline-queue-target="count">0</span>
</div>
```

The register's own script dispatches `pos:sale` with the sale in `detail.sale`, its id from `newSaleId()` of
`offline_queue.js`. The controller queues it in an IndexedDB database of its own — named by its `database` value,
`phil-commerce-pos-offline-sales` by default —, then sends the queue in order; it sends again when the page connects
and whenever the browser comes back online. The database survives a reload, a closed tab and a restarted tablet; a
sale queued twice under its id is kept once.

| Answer | What the queue does |
|---|---|
| 2xx whose JSON body names the sale's id | The sale is done, imported now or before |
| 4xx other than 401, 408 and 429 | The sale is set aside among the rejected, with its status, for someone to look at |
| None, a redirect, 401, 408, 429, 5xx, or a 2xx that does not name the sale | The flush stops; the sale and those after it wait |

The controller never follows a redirect (`redirect: 'manual'`): a session that expired while the register was
offline answers with a redirect to the login page, and the sale waits until the cashier signs in again, instead of
being taken for sent. A sale leaves the queue by its id once answered, so two tabs flushing the same database send a
sale twice at worst — which the server recognises — and never drop one unsent.

After each flush, the controller dispatches `flushed` with `{sent, rejected, left}`.

A refused sale was paid: do not leave it in the tablet. Once what it was refused for is fixed — a product sold again, a
method the register takes —, a button sends the rejected sales again; one refused again is set aside again:

```html
<button type="button" data-action="phil--commerce-pos-bundle--offline-queue#retry">Send the refused sales again</button>
```

The button goes inside the controller's element. In a script, `OfflineQueue.rejected()` lists them and `retry()` sends them.

## On the server

`OfflineSaleController` reads one sale, sent as `application/json` — any other type is refused with `415`, so that a
cross-site form cannot post one without the browser asking first:

```json
{"id": "0192f3c4-…", "session": "0192f3a0-…", "by": "cashier-7", "rung_at": "2026-11-03T14:05:00-05:00",
 "total": 2415, "tip": 200,
 "lines": [{"type": "product", "id": "TEA-1", "quantity": 2}],
 "payments": [{"method": "cash", "amount": 1415}, {"method": "debit", "amount": 1000, "approval": "A1B2C3"}]}
```

`OfflineSales` imports it only into a session of a main register (`409` otherwise), and never over an order that
exists already: a sale held on a phone is picked up at the counter with the network, never offline. It turns the
sale into an order numbered by its id, rung up in its session, **re-priced by the server** — the
prices, promotions and taxes of now —, and takes its payments up to what the order comes to. The register already
gave the change: the cash taken is the cash due, rounded. **A difference is never charged nor refunded silently**:
the imported sale keeps it, the server's total less the register's, for someone to review.

**The taxes are those of the zone the register sells in**: its session's, else its own, else its channel's
([register.md](register.md#the-tax-zone)). They are added to the prices or taken out of them as the session sells
([register.md](register.md#a-day-at-prices-that-include-the-taxes)). A channel closed since the sale still gives its zone,
and a register moved since keeps, for the sales of a session opened in a zone, the zone of that session.

A sale with no zone at all is imported **without tax**, since the customer already paid. A warning in the application's
log names the register, and nothing else of the sale. Give a zone to every register that charges taxes.

**A sale the stock no longer covers is imported all the same**: the customer paid and left with the goods. The imported
sale names the lines in `shortLines`, `['product:TEA-1' => 2]` — the units sold, not the units missing. The module moves
no stock: an application that reserves the stock of each order handles the shortage there, and corrects the count.

`rung_at` is an RFC 3339 moment with seconds and an offset or `Z`, a fraction allowed: what `Date.prototype.toISOString()`
gives, `2026-11-03T19:05:00.000Z`, is read. A date or time that does not exist — the 30th of February — is refused,
not rolled over. `total`, `tip` and each payment's `amount` are 0 to 10^12 minor units, a line's `quantity` 1 to
100000, and every payment is in cash or a method the register records (`recorded_methods`).

| Answer | Meaning |
|---|---|
| `201` | Imported now: `{"id": …, "discrepancy": 0, "short": []}`; `short` names the lines the stock no longer covered, `["product:TEA-1"]` |
| `200` | Already imported into the same session: the same answer, nothing done |
| `403` | The application's `OfflineSaleGate` refused the sale |
| `409` | The session is unknown or closed — sync before closing the session —, its register is mobile, or the sale's id is an order's number already, or that of a sale imported into another session: the same answer, which tells neither |
| `413` | The body is longer than `OfflineSaleController::MAX_BODY`, 1 MiB, the default ceiling of `phil/safe-http`: a `Content-Length` past it is refused before a byte is read, and a body without one is read to one byte past it and no further |
| `415` | The body was not sent as `application/json` |
| `422` | The sale cannot be read, is out of bounds or overflows once re-priced, is paid by a method the register does not take, or sells what is no longer sold |

Every error is an RFC 9457 problem, `application/problem+json`: a stable `type`, `urn:phil:problem:offline-sale:` then
`forbidden`, `conflict`, `too-large`, `unsupported-type` or `invalid`, and words that never change. The reason — the
session, the amount or the method refused — is a warning of the application's log, never in the answer.

## The sales imported without tax

Before 0.6.0, every offline sale was imported without tax, and one with no tax zone still is. This command lists them, by
id, and changes nothing:

```console
bin/console phil:commerce-pos:untaxed-sales --limit=50
bin/console phil:commerce-pos:untaxed-sales --limit=50 --after=0192f3c4-…
```

`--limit` is 1 to 500 sales, 50 by default; `--after` takes the last id of the page before, which the command prints when
more sales follow. Each line gives the sale, its register, when it was rung up and imported, whether its prices were to
include the taxes, and its discrepancy in minor units. It names no cashier and no customer.

The command lists the orders without a tax zone, and **cannot tell** why they have none:

- when the prices included the taxes, the total is right and the discrepancy shows nothing: only the tax taken out of
  it is missing;
- a sale that really was exempt, or a shop that charges no tax, is listed too, and owes nothing;
- a sale with a tax zone is never listed, even when that zone gave no tax: an exempt product, or a zone the tax rates do
  not know.

Correcting a sale is for the application and whoever keeps its books.

## Who may send a sale

The sale names its cashier, `by`, and its session, as the register sent them. Routing the controller behind the
application's access control decides who may post at all; **binding the sale to the signed-in user is the
application's**, through `Application\Contract\OfflineSaleGate`, which `OfflineSales` receives by autowiring:

```php
final class SignedInCashier implements OfflineSaleGate
{
    public function allows(OfflineSale $sale, CashSession $session): bool
    {
        $user = $this->security->getUser();

        return null !== $user
            && $sale->by === $user->getUserIdentifier()
            && $this->rosters->works($user, $session->register);
    }
}
```

Without a gate, the module takes `by` and `session` as sent: any user allowed to post could import a sale into
another register's session, in another cashier's name. Keep Symfony's `SameSite=Lax` session cookie, and add a CSRF
header of the application's own if its cookies are `SameSite=None`.
