# Symfony's sudo mode

Symfony 8.2 lets a voter deny an attribute with a request for re-authentication, and records on the token which
authentication methods the person proved, and when. The package plugs into both.

## The voter

`Symfony\PasskeyConfirmationVoter` decides `PASSKEY_CONFIRMED` on a `SensitiveAction` subject. It grants the
attribute when the signed-in person confirmed this action, with these parameters, recently enough for its `maxAge`.
Otherwise it denies it and calls `Vote::requestReAuthentication()`, so that the firewall starts its
`re_authentication_entry_point` instead of answering 403. It abstains on any other attribute or subject.

```php
use Phil\WebauthnStepUp\SensitiveAction;
use Phil\WebauthnStepUp\Symfony\PasskeyConfirmationVoter;

$action = new SensitiveAction('account.email', ['address' => $address], 300);
$this->denyAccessUnlessGranted(PasskeyConfirmationVoter::ATTRIBUTE, $action);
```

The voter only reads: an action confirmed for each use is still spent by `StepUp::spend()` in the controller, as
[Confirming an action](confirmation.md) shows.

## The re-authentication entry point

The firewall's `re_authentication_entry_point` receives the request and the token. For `PASSKEY_CONFIRMED`, it sends
the person to the application's confirmation page, which knows which action it confirms:

```php
use Phil\WebauthnStepUp\Symfony\PasskeyConfirmationVoter;
use Symfony\Component\Security\Http\SecurityRequestAttributes;
use Symfony\Component\Security\Http\EntryPoint\ReAuthenticationEntryPointInterface;

final readonly class ConfirmationEntryPoint implements ReAuthenticationEntryPointInterface
{
    public function startReAuthentication(Request $request, TokenInterface $token): Response
    {
        if (PasskeyConfirmationVoter::ATTRIBUTE === $request->attributes->get(SecurityRequestAttributes::RE_AUTHENTICATION_ATTRIBUTE)) {
            return new RedirectResponse($this->urls->generate('confirm_action', ['back' => $request->getRequestUri()]));
        }

        return new RedirectResponse($this->urls->generate('login'));
    }
}
```

```yaml
security:
    firewalls:
        main:
            re_authentication_entry_point: App\Security\ConfirmationEntryPoint
```

## The proofs of the token

After a confirmation, `Symfony\AuthenticationProofs::record()` adds it to the token's authentication proofs:

```php
use Phil\WebauthnStepUp\Symfony\AuthenticationProofs;

$confirmation = $stepUp->confirm($user, $action, $request->getContent());
AuthenticationProofs::record($tokenStorage->getToken(), $confirmation);
```

It records the RFC 8176 methods a passkey with user verification proves: a key held, `hwk`, or `swk` for a passkey
synced between devices; the user present, `user`; and two factors, `mfa`, the key and the verification. Proofs the
token already holds stay, the newer time winning. `IS_AUTHENTICATED_RECENTLY` and `IS_AUTHENTICATED_VERY_RECENTLY`
then hold for the whole site, as a sudo mode does, until their lifetimes run out. Symfony keeps the token in the
session at the end of the request. A token without `setAuthenticationProofs()`, which Symfony requires from 9.0 only,
keeps nothing: `record()` returns `false`.

`phil/identity-provider-bundle` records `hwk` for every passkey sign-in, synced or not; this package records `swk` for a
synced passkey, as RFC 8176 tells them apart by the authenticator's backup flag. The two live side by side: the
bundle counts `swk` among its strong proofs, and both record `mfa` for a verified passkey, which is what their voters
look for. The shared `phil/webauthn` library will settle the one rule for both.

Both levels can be used together: the sudo mode for the pages of the account, `PASSKEY_CONFIRMED` for the actions
that must be confirmed one by one.

## The session store

`Symfony\SessionStore` keeps the challenges and the confirmations in the session of the current request. They end
with the session, at sign-out among others, and never serve in another browser. The session keeps the last 32
challenges and the last 32 confirmations, the oldest forgotten first; its keys are digests, so it holds no action in
clear.

Each request works on a copy of the session, written back at its end. Two requests at once that spend the same
confirmation both see it unless the session handler locks the session for the length of a request: PHP's native
files handler and `PdoSessionHandler`, by default, do; `RedisSessionHandler` and `MemcachedSessionHandler` do not.

## The locked store

`Symfony\LockedStore` puts a store shared by every server, over a cache or a database, under a symfony/lock lock for
each person and action. Of two requests that spend the same confirmation at once, the second waits, then finds it
gone; the same for a challenge answered twice. Writes take the lock too; reads do not. Each lock lives 30 seconds at
most if its process dies holding it.

Here `App\Security\StepUpStore` is the application's store, over its cache or its database:

```yaml
services:
    App\Security\StepUpStore: ~
    Phil\WebauthnStepUp\Symfony\LockedStore:
        arguments:
            $challenges: '@App\Security\StepUpStore'
            $confirmations: '@App\Security\StepUpStore'
            $locks: '@lock.factory'
    Phil\WebauthnStepUp\Contract\ChallengeStore: '@Phil\WebauthnStepUp\Symfony\LockedStore'
    Phil\WebauthnStepUp\Contract\ConfirmationStore: '@Phil\WebauthnStepUp\Symfony\LockedStore'
```

It needs `symfony/lock`, which the package suggests, and a lock store every server reaches, such as Redis or the
database; a `FlockStore` serves one server only. Over the session, the lock adds nothing: each request reads its own
copy.
