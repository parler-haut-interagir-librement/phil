# Federated providers

The module `external` links identities of federated providers — Google, GitHub, another OpenID Connect provider — to
accounts. One package per provider implements the port `ExternalProvider` and is tagged
`phil_identity_provider.external_provider`; the bundle keeps the subject the provider gives the person, never its
tokens.

## The port

```php
use Phil\IdentityProviderBundle\Application\ExternalIdentity;
use Phil\IdentityProviderBundle\Infrastructure\Federation\Contract\ExternalProvider;
use Phil\IdentityProviderBundle\Infrastructure\Federation\ExternalStart;

final class ExampleProvider implements ExternalProvider
{
    public function name(): string { return 'example'; }
    public function label(): string { return 'Example'; }

    public function start(Request $request, string $callbackUrl): ExternalStart
    {
        // Redirect to the provider with a new random state and a PKCE challenge, both kept in the session.
        return new ExternalStart(new RedirectResponse($url), $state);
    }

    public function state(Request $request): ?string
    {
        // The state of the answer, as it came; in the query here, in the body for a provider that posts it.
        return $request->query->has('state') ? $request->query->getString('state') : null;
    }

    public function finish(Request $request, string $callbackUrl): ExternalIdentity
    {
        // Check the state, exchange the code, read the identity; throw Refused::because('external.failed') otherwise.
        return new ExternalIdentity('example', $subject, $email, $emailVerified, $name);
    }
}
```

`/login/with/{provider}` calls `start()`; the provider comes back to `/login/with/{provider}/callback`, which the
firewall's `ExternalAuthenticator` answers by calling `finish()`. The provider checks its state itself in `finish()`; the
bundle reads it too, through `state()`, to tell which start a link belongs to.

## The rules

`ExternalIdentities` decides, in order:

1. an identity already linked signs its account in — and is refused with `external.linked_elsewhere` when someone else
   is signed in;
2. someone signed in links the identity to their own account, only when they asked for it from their account page —
   refused with `external.link_unconfirmed` otherwise;
3. an identity whose address an account already has is refused with `external.email_known`: the person signs in to
   that account and links the identity from it. Accounts are never merged on an address the provider did not verify,
   and on a verified one only when `external.link_verified_email` is on and the account verified it too;
4. otherwise, with `external.register`, a new account without a password is created and linked, its address verified
   when the provider verified it.

An external sign-in states no method: an account with an authenticator application is asked its code next.

## The page

`/account/identities` lists the identities linked to the account, offers the providers installed, and unlinks one after
a recent proof — never the last way to sign in of an account without a password nor a passkey.

A new identity is linked from a page of its own, `GET /account/identities/link/{provider}`, which asks for a recent proof
(`PHIL_STEP_UP`) — the person comes back to it once they gave one — and says what the link allows. Its button,
`POST /account/identities/link/{provider}`, needs the recent proof and the CSRF token: it starts the provider and keeps
in the session the intent to link that provider to that account, with the `state` of that start, for ten minutes
(`LinkIntents`). The callback takes the intent, once, and links only for the account and the provider it names, when the
answer brings back the same `state`: a link left halfway at the provider does not serve the answer of another start. A session alone that reaches the callback — a page of another site that sends the
signed-in person to a provider, with an identity of its own — links nothing.
