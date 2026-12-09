# Confirming an action

A confirmation takes two requests, the second one the browser's answer, and the action happens in a third or with
the second.

## The action

A `SensitiveAction` names what is about to happen, with the parameters that make it this action and not another:

```php
use Phil\WebauthnStepUp\SensitiveAction;

$delete = new SensitiveAction('site.delete', ['site' => 42]);                 // one confirmation for each use
$email = new SensitiveAction('account.email', ['address' => $newAddress], 300); // good for five minutes
```

The name is 1 to 128 characters of lower-case letters, digits, dots, dashes and underscores. The parameters map names
to scalar values or null; a name made of digits only is refused, as PHP turns it into an integer key. Their order does
not matter: the digest sorts them. The third argument, `maxAge`, is the seconds a confirmation stays good, up to a
day; `0`, the default, asks for one confirmation for each use.

## The options

```php
$options = $stepUp->options($user, $delete);

return new JsonResponse($options);
```

`options()` gives the options of `navigator.credentials.get()`: a challenge made of 16 random bytes and the digest of
the action, the relying party identifier, the timeout, the person's passkeys, and `userVerification: "required"`. It
keeps the challenge for this person and this action. A person without passkey gets `Exception\NoPasskey`: the
application offers its own fallback, such as the password, or asks them to add a passkey first.

## The browser's side

```js
const options = await (await fetch('/confirm/site-delete/42/options', { method: 'POST' })).json();
const credential = await navigator.credentials.get({
    publicKey: PublicKeyCredential.parseRequestOptionsFromJSON(options),
});
await fetch('/confirm/site-delete/42', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(credential.toJSON()),
});
```

`parseRequestOptionsFromJSON()` and `toJSON()` are part of WebAuthn Level 3 and of every current browser.

## The answer

```php
use Phil\WebauthnStepUp\Exception\Refused;

try {
    $confirmation = $stepUp->confirm($user, $delete, $request->getContent());
} catch (Refused $refused) {
    return new JsonResponse(['error' => $refused->reason], 403);   // step_up.refused or step_up.expired
}
```

`confirm()` verifies the answer, records the use of the passkey through `CredentialSource::recordUse()`, keeps a
`Confirmation` and returns it. The challenge is spent by the first answer, whether it holds or not. The application
reads the body of the request with a bound of its own; the package refuses an answer longer than 16 KiB anyway.

`Refused::$reason` is a translation key: `step_up.expired` when the challenge was used, never issued, or is older than
the timeout, so that the page offers to start again; `step_up.refused` for every answer that does not verify, whatever
went wrong. The exception's message says what went wrong, for the logs, never for the page.

## Acting

An action with a freshness asks `isConfirmed()`, as often as it likes, until the confirmation is older than `maxAge`:

```php
if (!$stepUp->isConfirmed($user, $email)) {
    // Ask for a confirmation first.
}
```

An action confirmed for each use calls `spend()` as its gate, right before it acts. `spend()` tells whether a fresh
confirmation was there and removes it, so that one confirmation never serves twice; a confirmation never spent lapses
after `SensitiveAction::ONCE_WINDOW`, two minutes.

```php
if (!$stepUp->spend($user, $delete)) {
    throw $this->createAccessDeniedException();
}

$sites->delete(42);
```
