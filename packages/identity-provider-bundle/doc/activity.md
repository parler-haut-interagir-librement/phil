# Recent activity

The page `/account/activity` shows an account what it went through lately, so that its owner spots what they did not
do: the sign-ins and the failed attempts, the devices and methods that can sign in to it, and the changes an attacker
who got in would make first. It reads the events the bundle already writes to the audit trail; it records nothing of
its own.

## What the page shows

The events of the account over the last `activity.days` days, the latest first, at most `activity.limit` of them,
each with its group, its date and the device of its session; the current session is marked. A link leads to the
account page and, with the module `sessions`, to the devices and sessions, to change the password and sign the other
sessions out.

The page tells where and when the account is used, which is worth as much to someone at an unattended computer as to
its owner: it asks for a recent proof, as the sensitive actions do ([step-up.md](step-up.md)). Past
`step_up.lifetime` seconds since the last proof, it sends the person to `/reauthenticate` and back.

| Group | Events |
|---|---|
| Sign-in (`sign_in`) | `identity.session.opened`, `identity.session.closed`, `identity.sign_in.failed`, `identity.account.locked`, `identity.sign_in.risky`, `identity.recovery_codes.used`, `identity.second_factor.failed`, `identity.second_factor.locked`, `identity.login_link.sent`, `identity.oidc.token_reuse` |
| Device or method (`device`) | `identity.passkey.added`, `identity.passkey.removed`, `identity.totp.enabled`, `identity.totp.disabled`, `identity.phone.verified`, `identity.phone.removed`, `identity.external.linked`, `identity.external.unlinked` |
| Sensitive change (`change`) | `identity.account.registered`, `identity.account.registration_for_known_email`, `identity.account.email_change_requested`, `identity.account.email_changed`, `identity.account.renamed`, `identity.account.state_changed`, `identity.account.unproven_methods_removed`, `identity.address.set`, `identity.address.removed`, `identity.links.revoked`, `identity.password.changed`, `identity.password.reset_requested`, `identity.password.reset`, `identity.recovery_codes.generated`, `identity.consent.granted`, `identity.consent.withdrawn` |

The page leaves out the events without an account (clients registered, keys rotated), the routine ones of the
provider (tokens issued at each refresh, tokens revoked by a client), those that follow from another one shown (an
address verified after it was set) and the erasure of the account. `IdentityEventType::activityKind()` says where
each event goes; `null` for one left out.

The device of an event comes from the session identifier the event recorded: the device of that session while it is
open, and once it is closed, the device `identity.session.opened` recorded — the coarse name of the sessions page,
such as "Firefox on Linux", a browser family and a system family, never a version, an address or the user agent
itself. An event of a session opened before the period the page reads, and since closed, shows without it.

The identifiers of an event — the session, its device, the provider of a linked account, the client of a consent —
are read through the application's `PayloadReader` for `phil/audit-bundle`, the inverse of its serializer. Without
one, `JsonPayloadReader` reads a payload written as a JSON object, the encoding most canonical serializers write:
its scalar fields by name, its nested values left out, and nothing from a payload in another encoding, nested more
than two levels deep, or longer than 4096 bytes. An event whose payload the reader cannot read shows its kind and date
alone.

## Where it reads

With `activity.log: auto`, the default, the page is on when the events are written to `phil/audit-bundle`: `audit` on
`auto`, and that bundle registered, before or after this one, with its `serializer` set: without a serializer it has no
trail, nothing is recorded and the page stays off, which the log of the container's compiler says. `AuditBundleActivityLog` then reads the rows of the segment `identity` whose actor is the account, through `AuditLog`, which holds every read
to the current tenant.

```yaml
phil_identity_provider:
    activity:
        log: auto     # or none, or the id of an ActivityLog
        days: 90      # how far back, 1 to 3660
        limit: 50     # the most events shown, 1 to 500
```

`activity.log: none` turns the page off: no route, no link from the account page. An application that writes its own
trail through an `AuditRecorder` reads it back through `Application\Contract\ActivityLog` and names that service in
`activity.log`. Without a log to read, the module `activity` stays off whatever the configuration of the others.

`RecentActivity` reads the log lazily, the latest first, and stops once it holds `activity.limit` events or read 5000
of them: an account whose tokens are refreshed often costs a bounded read.

## What comes next

The events of Symfony Security — a sign-in by any authenticator, a switch of user — will complete the page once
`phil/audit-bundle` records them itself.
