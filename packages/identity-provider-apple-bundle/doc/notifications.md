# Notifications

Apple tells the application, server to server, when something changes for an Apple ID that signed in to it: the
person stops using Sign in with Apple with the application, deletes their Apple ID, or stops or resumes the mail of
their private relay address. The package receives these notifications and closes the sessions they call for.

## The endpoint

With `notifications.enabled: true`, `POST /identity/apple/notifications` — under the prefix of the package's routes —
receives Apple's notifications. Register its address at Apple, on the primary App ID — the only identifier Apple
registers it on —, as the **Server-to-Server Notification Endpoint**. While the option is off, the endpoint answers
`404`.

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
3. Its `aud`: one of `notifications.audiences`, required when the receiver is on — the primary App ID; see
   [Configuration](configuration.md#the-audiences-of-the-notifications).
4. Its `iat`: not past the clock skew in the future, and not older than `notifications.max_age`.
5. Its `events`, a JSON object Apple gives as a string: a `type` and a `sub`, printable ASCII of 1 to 255 bytes, and an
   `event_time`, read as seconds, as Apple's documentation shows it — or as milliseconds when the number is too large
   for seconds, as Apple sent it in 2021.

A notification is known by its `jti`, or by the SHA-256 of its token when it has none, and is acted on once: it is
reserved under a lock before it is acted on, marked once it was, for as long as `max_age`, and given back when anything
fails halfway, so that Apple's retry does the work.

## What each notification does

| Type | Sessions of the linked account | Link | Event |
|---|---|---|---|
| `consent-revoked`: the person stopped using Sign in with Apple with the application | closed | kept, or removed with `unlink_on_consent_revoked: true` | dispatched |
| `account-deleted`: the person deleted their Apple ID; `account-delete`, as Apple's documentation spelled it until it was corrected, is read the same | closed | removed, or kept with `unlink_on_account_deleted: false` | dispatched |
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

- **Revoking at Apple (`/auth/revoke`).** The package keeps no Apple token: a refresh token is a lasting credential,
  and keeping one to revoke it later would put it at rest for the life of the account. Apple's tech note TN3194 gives
  the way without a token: delete the account's data, point the person to the settings of their Apple ID to stop using
  it with the application, and act on the `consent-revoked` that follows, as this receiver does. An app on the App
  Store, which must let people delete their account, follows the same steps.
- **The team transfer (`transfer_sub`).** When an application moves to another team, Apple gives each person a
  transfer identifier, which also comes in the ID token as `transfer_sub`. The package neither reads it nor links on
  it: it is no subject. Moving the links is an operation of its own: the old team exchanges each subject for its
  transfer identifier at Apple's `/auth/usermigrationinfo`, the new team exchanges those for subjects of its own within
  60 days of accepting the application, and rewrites the linked identities. Until then, a person whose link was not
  moved signs in as an Apple ID linked to no account.
