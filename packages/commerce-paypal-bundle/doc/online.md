# Online payments

`PayPalPaymentGateway` is the `PaymentGateway` of phil/commerce-bundle for the payments the buyer makes on PayPal's
own pages. It answers for the methods of `methods`, `paypal` by default.

## The order

`Payments::start()` hands the payment to the gateway, which creates an order of PayPal's Orders API v2:

- for the payment's own amount, which phil/commerce-bundle computed from the order;
- with the payment's id as its `reference_id` and `custom_id`, and the description of `description`;
- with the return and cancel pages of the configuration, `PAY_NOW` as the button's words, and no shipping address
  asked of the buyer, since the shop collects its own;
- under the request id `phil-payment-<payment id>`: a double click or a retry after a timeout gives the same order.

The payment is then named by the order's id, and the buyer is sent to the address `PaymentStart::$redirectUrl` gives,
a page of `paypal.com`.

## Completing the order

An order the buyer approved moves no money until the shop completes it. The gateway completes it:

- when PayPal posts `CHECKOUT.ORDER.APPROVED` to the webhook, which then reads as processing;
- or sooner, when the return page calls `PayPalPaymentGateway::complete($payment)`, which answers `false` when PayPal
  refuses — the buyer's funding declined.

Both send the request id `phil-complete-<order id>`, and an order PayPal says is already captured or authorized counts
as completed: the order is completed once. An approval PayPal refuses to complete reads as failed, and the buyer can
start a new payment.

## Capturing later

With `manual_capture: true`, the order is only authorized. `Payments::capture()` then asks the gateway to capture part
or all of the authorization, as its final capture: PayPal releases the rest to the buyer. The request id
`phil-capture-<payment id>` makes a capture asked twice take the money once.

PayPal honours an authorization for three days, and lets it be captured within 29: capture before then.

## Refunds

`Payments::refund()` asks the gateway to refund part or all of the payment: it refunds the order's capture, under the
key phil/commerce-bundle gives, and writes `phil-order-<order id>` in the refund's `custom_id`, which its webhook reads
back. The refund is recorded when `PAYMENT.CAPTURE.REFUNDED` says it completed.

## What the gateway declares

`capabilities()` declares refunds, whole or partial, always; a capture later, whole or partial, with `manual_capture`.
It does not declare a charge without the buyer: PayPal's vault is not written.

## The amounts

The amounts are written as PayPal writes them, a currency code and a decimal value. The currencies are those of
PayPal's REST API, but for the Hungarian forint and the New Taiwan dollar, which PayPal takes without decimals where
ISO 4217 counts two: they are refused rather than rounded.
