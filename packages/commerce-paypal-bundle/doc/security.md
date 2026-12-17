# Security

## Credentials

The client id and the secret come from Symfony secrets, and only `PayPalApi` holds them, with the access token they
give. No exception, log or answer names them; the constructor's parameters are `#[SensitiveParameter]`. The REST app
of the live service is not the sandbox's: `environment` says which host the requests go to.

## The verification

A webhook is admitted only when PayPal says it sent it to the webhook of `webhook_id`. The headers are checked before
PayPal is asked — the certificate's address must be on `api.paypal.com`, `api-m.paypal.com` or their sandbox hosts —,
so a forged request costs one call at most. The event is sent to PayPal byte for byte, inside the request, so that
what PayPal verifies is what the gateway reads.

The bundle never reads a request: phil/commerce-bundle's route gives it a body already bounded.

## Replays

The event's id is the notification's id: phil/commerce-bundle applies a notification once per payment, so a replay
changes nothing. PayPal's verification has no time window of its own, and the adapter adds none, since PayPal sends an
event again for days.

## Amounts and requests

An order is created for the payment's amount, which phil/commerce-bundle computed from the order, never for an amount
of the request. A capture and a refund are in the currency of their payment. Every request that moves money carries a
`PayPal-Request-Id`, so that a retry is applied once. Only a PayPal id — letters, digits and `-` — is put in a path.

## Logs

The calls PayPal could not answer or refused are logged on the `payment` channel, by method, path, status, PayPal's
error name and issue and its debug id: never a request's body, which names amounts and pages, nor the credentials.

## The network

Every request goes through phil/safe-http: HTTPS to PayPal's host only, no redirect, answers read up to 1 MiB within a
minute.
