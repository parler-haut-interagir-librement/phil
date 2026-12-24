# Privacy

The storefront keeps what a sale needs, where the sale is, for as long as the application sets.

## Before checkout

A cart holds products and a token. The browser keeps the token in the cookie `phil_cart`, `HttpOnly`, `Secure`,
`SameSite=Lax`; the store keeps its SHA-256, the order's number, the channel, and when the cart was opened and last
touched. Nothing names the person.

A cart nobody touched for `cart_idle_days` (30 by default) and never taken to checkout is let go by
`phil:storefront:sweep`: its row is deleted, so the cookie names nothing, and its order, still a cart, is cancelled.

## At checkout

The email address and the shipping address are copied into `phil_storefront_checkout`, beside the order, and nowhere
else: no customer record is made of them unless the buyer ticks the box that asks for one, and the box is shown only
when the application's `CustomerAccounts` makes such records.

| Kept | Where | For how long |
|---|---|---|
| Email address, shipping address | `phil_storefront_checkout` | `guest_retention_days` after the placement (365 by default), then forgotten by `phil:storefront:sweep` |
| Whether the buyer asked for an account | `phil_storefront_checkout` | As the addresses |
| Payment method, idempotency key, moments | `phil_storefront_checkout` | With the order |
| Lines, taxes, totals, payments | The core's tables | As the application keeps its orders |
| The customer who claimed an order | `phil_storefront_checkout` | With the order |
| The identifier of a claim, never its link, and the moment its email left | `phil_storefront_checkout` | With the order |
| The hash of a claim link's token, the order's number | The tables of `phil/access-links` | Until the application deletes the closed invitations |
| The SHA-256 of a payment link's token, the order's number, its moments | The core's `phil_commerce_payment_link` | With the order |

The fingerprint of the order reviewed is in the page's form only: it is compared at the placement and never stored.

Forgetting clears the addresses and the request for an account; the order keeps what accounting needs.

## Nothing else leaves

- No message of the bus carries personal data: with `claims.bus`, the storefront dispatches `SendClaimLink`, which
  holds the order's number and the locale only, never the address, the name or the link.
- No log line carries an address or a token: the refusals name the rule, never the value typed.
- No URL carries personal data. The claim link carries its token in its query string, as `phil/access-links` writes
  it, and its page is sent with `Referrer-Policy: no-referrer`; so is the payment link, whose page shows the order
  and never the buyer's email or address.
- No third-party script, pixel or font: the templates load nothing the application does not add.

The claim email is sent through Symfony Mailer's transports, never through `MailerInterface`: even when the
application routes Mailer's `SendEmailMessage` to a Messenger transport, the address and the link wait in no queue.
The worker that handles `SendClaimLink` reads the address from the order, issues the link and sends the email itself;
a transport that refuses it throws, and Messenger retries the message. An application that replaces
`ClaimLinkSender` keeps the same rule: send at once, and never queue the address or the link.
