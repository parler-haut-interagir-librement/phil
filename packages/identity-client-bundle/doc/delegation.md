# Acting for someone else

A provider can let someone sign in on behalf of a user: a support agent, a parent, an assistant. The ID token is then
about the user, and its `act` claim ([RFC 8693, section 4.1](https://www.rfc-editor.org/rfc/rfc8693#section-4.1)) names
who acts.

## Refused by default

A sign-in with an `act` claim fails, and lands on `paths.failure`. The account is not touched: the `UserProvisioner` is
not called. The refusal is logged as a warning, with the subject, the actor and the issuer of the actor.

The claim is read in the ID token, and in the answer of the UserInfo endpoint with `claims_source: userinfo`.

## Accepting it

```yaml
phil_identity_client:
    delegation:
        enabled: true
```

The user is signed in as usual, and three places say who acts:

| Where | What |
|---|---|
| The log | A notice with `subject`, `actor` and `actor_issuer`, null when the provider gives no issuer |
| `UserSignedIn::$actor` | The subject of the actor, null when the user acts for themselves |
| The security token | The attributes `phil_identity_client_actor` and `phil_identity_client_actor_issuer`, for as long as the session |

Read the attribute to show a banner, or to refuse what only the user may do:

```php
$actor = $token->hasAttribute('phil_identity_client_actor') ? $token->getAttribute('phil_identity_client_actor') : null;
```

Someone who acts for a user has every right of that user in the application: the bundle takes none away.

An `act` claim that names nobody, without a `sub` of 1 to 255 bytes, stays refused: the log could not say who acted. In
nested claims, the outermost actor is the one who acts; the others acted before, and are ignored.

## During the session

- With `refresh.enabled`, a renewed ID token that names another actor than the one who signed in ends the session. One
  without the claim changes nothing.
- Once `delegation.enabled` is turned off again, the sessions in which someone acts for the user end at their next
  request.

Both dispatch `LocalSessionEnded` with the reason `DelegationRefused`. A session opened before version 0.5 does not know
that someone acts in it, and lives until the [session cap](logout.md).

SAML has no such claim: this setting is about OpenID Connect sign-ins only.
