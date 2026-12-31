# Journeys

Each page of the storefront, under the prefix the application imports the routes with. A GET page changes nothing;
every change is a POST that carries the CSRF token and answers with a 303 to a GET page, so that a reload repeats the
GET. The pages of a person — cart, checkout, account, claim — are sent with `Cache-Control: no-store, private`,
`Referrer-Policy: same-origin` (`no-referrer` on the claim page) and `X-Robots-Tag: noindex`.

## List — `GET /`

The products the channel lists, by SKU, with the catalogue's `ProductListing`: families and products of their own,
never the variants, which their family's page offers, nor what the channel leaves to its direct link or hides.

The query string carries the filters and the cursor, so that a filtered page is a link to share:

| Parameter | What it keeps |
|---|---|
| `category` | The products of a category of the catalogue's `ProductClassification`, its whole branch included. |
| `available=1` | Only what can be ordered now. |
| `min`, `max` | A range of base prices, in minor units. |
| `after` | The cursor of the next page, which the page's "Next page" link gives. |

A value that cannot be one is left out rather than refused. The listing has no filter of its own, so the list reads it
in chunks of 100 and keeps what passes; at most five chunks are read for one page, and a page that found fewer
products than asked still gives the cursor where reading stopped.

## Product page — `GET /products/{sku}`

The product's name in the page's locale, its attributes, its price from the core's unit price resolvers — the
channel's price books among them, as the cart will price it — unless the channel hides it, and the form that adds it
to the cart while it can be ordered. A family offers its variants still sold in a list. A withdrawn or hidden product
answers 404; one left to its direct link has its page.

When a rule refuses a single unit, as those of `phil/commerce-wholesale-bundle` may, the price is that of the smallest
quantity allowed, from the core's `SmallestQuantity` port. The page gives that quantity and what it costs, the form
starts at it, and a variant names its own in the list. The page is the same for everyone: a rule kept for one customer
group is not on it.

A product whose sale is reserved answers 404, as one that does not exist, to a shopper its audience does not admit:
the customer of `CustomerAccounts` in the groups of `CustomerGroups`. When its audience is announced, its page has the
price without the form. A family leaves out the variants reserved to others. Such a page varies by shopper: it is sent
with `Cache-Control: private, no-store`. See
[Reserved sales](https://github.com/parler-haut-interagir-librement/commerce-catalog-bundle/blob/main/doc/reserved-sales.md).

The page carries the product's schema.org `Product` in a `<script type="application/ld+json">`, with no token and no
offer when the price is hidden or the product is a family. A minimum quantity is its offer's `eligibleQuantity`. A
product the channel does not let order is `OutOfStock`.

## Cart — `GET /cart`, `POST /cart/add`, `POST /cart/update`

The first product added opens a cart: an order of the channel in the cart state, numbered by `OrderNumbers`, and a
random token of 192 bits in the cookie, of which only the SHA-256 is stored. The next products go to the same cart;
once its order is placed, the next product opens a new one.

- `POST /cart/add` takes `sku` and `quantity`; the price is always the server's.
- `POST /cart/update` takes `lines[]` and `quantities[]`, a quantity of 0 taking the line out, or `remove`, the line's
  reference.
- The cart page renders the Live Component `PhilStorefrontCart`, a plain form posting to `/cart/update`, whose buttons
  the component takes over when JavaScript runs. Each action names its line, never its position: when the cart changed
  in another tab and a line shown is gone, nothing is changed and the page says so.

A line holds 1 to `max_quantity` units. A product the channel does not let order or reserved to others, an unknown SKU or
a quantity out of bounds answers 422 with a page that says so. A quantity a rule refuses — the minimum of
`phil/commerce-wholesale-bundle`, say — answers with the rule's own message, and the cart's component keeps the quantities
typed.

## Checkout — `/checkout`, `/checkout/delivery`, `/checkout/review`, `POST /checkout/place`

1. **Details** (`/checkout`): the email address and the shipping address, copied into the checkout beside the order,
   and, when the store makes customer records and the buyer is signed out, the box that asks for one. The address
   sets the order's tax zone through `TaxZones`, and the core's processors tax it.
2. **Delivery** (`/checkout/delivery`): the methods of `DeliveryOptionSource`, with what each costs the order. Without
   any, the step is skipped. A method chosen and no longer offered — the cart, the address or the store changed — brings
   the buyer back here from the review and from the placement, even when no other method is left: the page then links to
   the details and to the cart.
3. **Review** (`/checkout/review`): the lines, the taxes and the total, the address, the payment method among the
   `payment_methods` the core accepts now — a method no gateway answers for is left out —, and an idempotency key of 192
   random bits in the form, with the fingerprint of what the page shows: the number of the order, its lines, charges and
   total, the delivery and the addresses. The issues the core keeps on the cart are listed above: a price changed, with
   the price the buyer saw and the new one, and the form `POST /checkout/acknowledge` that accepts the new prices; a
   line no longer sold, with the way back to the cart; a payment method withdrawn, which another choice resolves.
4. **Place** (`POST /checkout/place`): the core's `OrderModifier` reviews the cart against what is sold now and
   places it, then its payment is started through the core's `Payments` for what is left to pay. A review that finds
   an issue places nothing: the issue is committed with the cart and the buyer is sent back to the review. So is a buyer
   whose order is no longer the one reviewed, because another tab changed it or a promotion ended: the review says so
   and shows the order as it is now. The same
   key on an order placed already answers with a 303 to the confirmation and starts no second payment; another key is
   refused. When the first submission stopped before it recorded any payment, the same key starts that payment, by the
   method the order was placed with, from 90 seconds after the placement on: earlier, the first submission may still be
   waiting for the processor, and the buyer lands on the confirmation, which offers to pay.

   With `phil/commerce-logistics-bundle`, the placement reserves the units of the order in the same transaction. Buyers
   of one product who place their orders at the same moment are served one after the other, and a line the shelves no
   longer cover becomes an issue of the review. The units come back when the order is cancelled or expires unpaid:
   the application calls the core's `OrderExpiry::sweep()` on a schedule.

   - A gateway that gives a redirect sends the buyer to the processor's https page.
   - One that gives a client secret renders `checkout/pay.html.twig`, which an application whose processor runs a
     script in the page overrides: the storefront loads no third-party script.
   - Otherwise the buyer lands on the confirmation.
   - A payment that fails to start — the core refuses it, or the processor is out of reach — leaves the order placed,
     and the buyer lands on the confirmation, which offers to pay it again.

## Confirmation — `GET /checkout/complete`

The order's number, lines and totals, read through the cart's cookie: no pixel, no script, no campaign parameter. For
a guest's order, with claims enabled, a form offers to send a claim link. An order that still owes, with no payment
under way, offers a form to pay it again.

## Pay again — `POST /checkout/pay-again`, `GET|POST /pay?token=…`

`POST /checkout/pay-again` creates a payment link of the core's `PaymentLinks` for the order of the browser's cart,
revokes its links still open, and sends the buyer to `/pay?token=…`. The link opens the order as it was placed, its
lines and prices kept, for the core's `payment_links.default_hours` (72 by default), and never once the order is
paid, cancelled or expired. Its page shows the order's number, lines and totals, never the buyer's email or address,
and the form that pays what is left by a method offered; a link replaced, used, expired or unknown opens the same
closed page, with a 404. `Application\PaymentRetries::link()` gives the token to an application that sends the link
itself, by email after a failed payment for instance.

## Claim — `POST /checkout/claim`, `GET|POST /claim?token=…`

`POST /checkout/claim` sends a one-time link to the address the order was placed with, once per order, and answers
the same whether a link went or not. With `claims.bus`, the request dispatches a `SendClaimLink` message, which holds
the order's number and the locale, and the worker that handles it issues the link and sends the email. When the mail
server refuses it, the failure is thrown, so that the message is tried again, and the next try sends another link of the
same claim; without a bus, the buyer asks again. An email whose sending is followed by a failure may leave twice: both
links open, for one claim. A worker stopped between the link it issued and the checkout it saves leaves a claim that no
retry finishes. The link opens
a page that names the order and changes nothing; a signed-in customer confirms it with a form, which attaches the
order to them, then uses the link. The page then opens no more; the same customer who confirms again is sent to the
order, so that a claim interrupted by a failure is finished with the same link, until the link expires.

## Account — `GET /account/orders`, `GET /account/orders/{number}`, `POST /account/orders/{number}/pay-again`

The orders of the signed-in customer — the customer they were placed for, or who claimed them —, the most recently
placed first, twenty a page. A visitor who is no customer is sent to sign in by Symfony Security; an order of another
customer is refused by the voter `phil_commerce_storefront.view_order`. The page of an order that still owes, with no
payment under way, offers the form that pays it again: `POST /account/orders/{number}/pay-again` creates a payment
link as the confirmation does and sends the customer to `/pay?token=…`; an order that owes nothing goes back to its
page.
