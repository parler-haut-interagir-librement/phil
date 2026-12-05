# Notifications

Apple tells the application, server to server, when something changes for an Apple ID that signed in to it: the
person stops using Sign in with Apple with the application, deletes their Apple ID, or stops or resumes the mail of
their private relay address. The package receives these notifications and closes the sessions they call for.

## The endpoint

With `notifications.enabled: true`, `POST /identity/apple/notifications` — under the prefix of the package's routes —
receives Apple's notifications. Register its address at Apple, on the Services ID, as the **Server-to-Server
Notification Endpoint**. While the option is off, the endpoint answers `404`.

Apple posts `{"payload": "<JWT>"}` as `application/json`. The endpoint answers:

| Status | When |
|---|---|
| `200` | The notification was acted on, or was received before. |
| `400` | It is refused: not JSON, not a token Apple signed, meant for another application, too old, or not shaped as Apple shapes them. The body says why, as `{"error": "invalid_notification", "description": "…"}`. |
| `503` | Apple's keys could not be read, or the notification could not be marked as received: `Retry-After: 60`, so that Apple sends it again. |

A body is read by phil/safe-http's `RequestBody::read()` before anything is checked: a `Content-Length` past 20 KiB is
refused before a byte is read, and the stream is read to one byte past 20 KiB and no further, whatever the header said.
Both are answered `400`, described as `The body is too long.`

## What is checked

1. The token's signature, against Apple's keys — the same keys, cached the same way, as the sign-in's.
2. Its `iss`: `https://appleid.apple.com`.
3. Its `aud`: one of `notifications.audiences`, the Services ID by default.
4. Its `iat`: not past the clock skew in the future, and not older than `notifications.max_age`.
5. Its `events`, a JSON object Apple gives as a string: a `type` and a `sub`, printable ASCII of 1 to 255 bytes, and an
   `event_time`, read as seconds — or as milliseconds when the number is too large for seconds.

A notification is known by its `jti`, or by the SHA-256 of its token when it has none, and is acted on once: it is
reserved under a lock before it is acted on, marked once it was, for as long as `max_age`, and given back when anything
fails halfway, so that Apple's retry does the work.

## What each notification does

| Type | Sessions of the linked account | Link | Event |
|---|---|---|---|
| `consent-revoked`: the person stopped using Sign in with Apple with the application | closed | kept, or removed with `unlink_on_consent_revoked: true` | dispatched |
| `account-delete`: the person deleted their Apple ID | closed | removed, or kept with `unlink_on_account_delete: false` | dispatched |
| `email-disabled`: the relay address no longer forwards | — | kept | dispatched |
| `email-enabled`: the relay address forwards again | — | kept | dispatched |
| any other type | — | kept | none |

The sessions are closed through the bundle's `Sessions`, which revokes the tokens issued in them; without the bundle's
`sessions` module, nothing is closed. A removed link leaves the account and its other ways to sign in: an account whose
only way was Apple then signs in by the bundle's account recovery. An Apple ID linked to no account is acknowledged and
nothing more.

The event `AppleNotificationReceived` carries the type, the account's identifier — null when the Apple ID is linked to
none —, the sessions closed, whether the link was removed, and the notification's stable identifier; never the subject
nor the address. An application stops mailing a relay address on `email-disabled` with a listener of its own.

## What is not done

The package keeps no Apple token, so it neither revokes one at Apple (`/auth/revoke`) when an account is deleted nor
needs to. The `transfer_sub` of an application moved to another team is not read.
