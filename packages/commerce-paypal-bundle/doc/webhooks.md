# Webhooks

## The webhook to create

In the developer dashboard, the app of the environment gets a webhook for the address of phil/commerce-bundle's route
with the method `paypal`, such as `https://shop.example/commerce/webhooks/paypal`, subscribed to these events:

- `CHECKOUT.ORDER.APPROVED`
- `PAYMENT.AUTHORIZATION.CREATED`
- `PAYMENT.AUTHORIZATION.VOIDED`
- `PAYMENT.CAPTURE.PENDING`
- `PAYMENT.CAPTURE.COMPLETED`
- `PAYMENT.CAPTURE.DENIED`
- `PAYMENT.CAPTURE.DECLINED`
- `PAYMENT.CAPTURE.REFUNDED`

Its id goes in `webhook_id`. `PayPalNotifications::EVENTS` lists the same events.

## The verification

Every delivery is verified before it is read: the five transmission headers — `PayPal-Auth-Algo`, `PayPal-Cert-Url`,
`PayPal-Transmission-Id`, `PayPal-Transmission-Sig`, `PayPal-Transmission-Time` — are checked for their shape, the
certificate's address must be PayPal's, and the body must be an event; then PayPal is asked, with the webhook's id
and the event as it came, whether it sent it. Only `SUCCESS` admits it.

A delivery refused is answered `400`. PayPal unreachable or failing makes the webhook fail, and PayPal sends the event
again.

## The events read

| Event | Reads as |
|---|---|
| `CHECKOUT.ORDER.APPROVED` | The order is completed, then processing; failed when PayPal refuses to complete it |
| `PAYMENT.AUTHORIZATION.CREATED` | Authorized |
| `PAYMENT.AUTHORIZATION.VOIDED` | Cancelled |
| `PAYMENT.CAPTURE.PENDING` | Processing |
| `PAYMENT.CAPTURE.COMPLETED` | Captured, for the amount captured |
| `PAYMENT.CAPTURE.DENIED`, `PAYMENT.CAPTURE.DECLINED` | Failed |
| `PAYMENT.CAPTURE.REFUNDED` | Refunded, for the amount refunded, once the refund completed |

An authorization or a capture names its order in `supplementary_data.related_ids.order_id`. A refund asked by the
gateway names it in its `custom_id`; one made in PayPal's dashboard names its capture, whose order the gateway asks
of PayPal.

Any other event — a dispute, a reversal, an event of another product —, a refund not completed, and an event whose
order cannot be read are acknowledged as ignored: phil/commerce-bundle answers `204` and logs them. Disputes are not
read yet: a dispute and its outcome are followed in PayPal's resolution center.
