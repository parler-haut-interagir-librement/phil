# Passkeys

The module `passkeys` lets an account register passkeys — discoverable WebAuthn credentials — and sign in with them,
without a password. A passkey cannot be phished: the browser signs only for the relying party it was created for.

## Configuration

```yaml
phil_identity_provider:
    modules: { passkeys: true }
    passkeys:
        rp_id: example.com
        origins: ['https://example.com', 'https://www.example.com']
        require_user_verification: false
```

`rp_id` is the registrable domain the passkeys belong to; every origin the pages are served from is listed. With
`require_user_verification`, an authenticator must verify the person by a PIN or a biometric.

## The ceremonies

| Step | Route | What happens |
|---|---|---|
| Registration options | `POST /account/passkeys/options` | Signed in, after a recent proof: a challenge kept in the session for one answer, the options of `navigator.credentials.create()`. |
| Registration | `POST /account/passkeys/register?name=` | The JSON of `PublicKeyCredential.toJSON()`, verified, kept. |
| Sign-in options | `POST /passkey/options` | A challenge; signed out, no credential listed, so the browser offers the passkeys it holds. |
| Sign-in | `POST /passkey/login` | `PasskeyAuthenticator` verifies the answer and signs the account in, or, signed in, re-authenticates it. |

The JSON requests carry the CSRF token in the header `X-CSRF-Token`. The answer of a registration or a sign-in is read
to one byte past `Passkeys::MAX_RESPONSE`, 32 KiB, and no further, with or without a `Content-Length`: a longer one is
refused with `passkey.refused`, unread when its `Content-Length` declares more.

## What is checked

`RelyingParty` checks, at registration:

- the client data: the ceremony `webauthn.create`, the challenge issued, an allowed origin, no cross-origin frame, which
  a `topOrigin` betrays too;
- the attestation object, read by a CBOR reader bounded in depth, items and lengths, and its statement as
  [Attestation](#attestation) says;
- the authenticator data: the SHA-256 of the relying party identifier, the user's presence, the verification when
  required, a passkey backed up only when it is eligible for backup, the credential and its COSE key — ES256 on P-256,
  RS256 of 2048 bits or more, or EdDSA on Ed25519.

At sign-in, the same client data checks with `webauthn.get`, the signature over the authenticator data and the hash of
the client data, the user handle when given, the backup eligibility, which never changes after the registration, and the
counter: when the authenticator keeps one, a value that does not move forward is refused, as a cloned authenticator
would show. Every refusal answers `passkey.refused`, so that a page tells nothing an attacker could use.

The proofs are `hwk`, or `swk` for a passkey synced between devices, and `user` (RFC 8176), and `mfa` when the
authenticator verified the person; phil/webauthn-step-up records the same.

## Attestation

Every passkey records its AAGUID — the make and model its authenticator names —, whether it may be synced to other
devices (backup eligible, the flag BE) and whether it is (backed up, BS, refreshed at each sign-in), the format of its
attestation statement and what that statement proved. `Passkey::aaguid()`, `isBackupEligible()`, `isBackedUp()`,
`attestationFormat()` and `attestationType()` expose them, and the event `identity.passkey.added` carries the passkey,
`aaguid`, `backup_eligible`, `synced` and `attestation`.

```yaml
phil_identity_provider:
    passkeys:
        attestation:
            conveyance: direct          # none, indirect, direct or enterprise
            trusted_roots: ['%kernel.project_dir%/config/attestation/vendor-root.pem']
            require_trusted: false
            allowed_aaguids: []         # empty for any
            denied_aaguids: []
            backup: allowed             # allowed, required or forbidden
```

With the conveyance `none`, the default, no attestation is asked for and a statement an authenticator sends anyway is
not read: the passkey records the type `none`, or `unverified` for a statement of another format, and its AAGUID is
what the authenticator claims. With another conveyance, `AttestationStatement` reads the statement:

| Statement | What is checked | Type |
|---|---|---|
| `none` | An empty statement. | `none` |
| `packed` without certificates | Signed by the passkey itself, with the algorithm of its key. | `self` |
| `packed` with certificates (`x5c`, at most five) | Signed by the first, a certificate of version 3 of the unit `Authenticator Attestation` that is no authority and names the passkey's AAGUID when it names one; each certificate signed by the next, the last by one of `trusted_roots`, all valid now. | `trusted`, or `unverified` when the chain reaches no trusted root |
| Another format (`tpm`, `android-key`, `apple`, `fido-u2f`, …) | Not read. | `unverified` |

A signature that does not verify, or an attestation certificate that breaks the rules of its format, refuses the
registration with `passkey.refused`. Only the type `trusted` vouches for the AAGUID: the vendor of the root says which
make and model holds the key.

`AttestationPolicy` then decides what the site accepts: `require_trusted` refuses a passkey of another type than
`trusted`; `allowed_aaguids` and `denied_aaguids` accept and refuse makes and models; `backup: forbidden` refuses a
passkey that may be synced, for a site that wants keys bound to one device, and `backup: required` one that may not. A
passkey that breaks the policy is refused with `passkey.not_accepted`, which tells its owner to try another
authenticator. Without `require_trusted`, an AAGUID list keeps honest authenticators out, not a forged one. The roots
are read when the container is built: clear the cache after replacing one.

## The list

`/account/passkeys` lists the passkeys of the account with their name, whether they are synced across devices, when
they were added and last used. A passkey is renamed at once; removing one needs a recent proof, and the last way to sign
in — the last passkey of an account without a password — cannot be removed.

## The Stimulus controllers

The templates `passkey/passkeys.html.twig` and `passkey/_sign_in.html.twig` drive the controller `passkey` of
`@phil/identity-provider-bundle`, which uses `PublicKeyCredential.parseCreationOptionsFromJSON()`,
`parseRequestOptionsFromJSON()` and `toJSON()`; a browser without them shows a message. A page of the application
includes `_sign_in.html.twig` beside its sign-in form.

`passkey/_invitation.html.twig` says to everyone that a passkey signs in without a password, even while password
sign-in is paused, with the button beside it, without conditional mediation. No page tells whether an account is
locked, so the invitation stands for the message of the lock that used to suggest it: the pages of a forgotten
password and of a sign-in link show it with the module `passkeys`, and the application may include it beside its own
sign-in form.

## Passkeys in the autofill

When the identifier field of the sign-in form holds `webauthn` in its `autocomplete`, the browser offers the site's
passkeys in that field's autofill, beside the saved addresses, through conditional mediation:

```twig
<input name="_username" type="email" autocomplete="username webauthn">
{{ include('@PhilIdentityProvider/passkey/_sign_in.html.twig') }}
```

On connection, the controller `passkey` of `_sign_in.html.twig` asks
`PublicKeyCredential.isConditionalMediationAvailable()`; when the browser has it and says yes, it fetches the sign-in
options and calls `navigator.credentials.get()` with `mediation: 'conditional'`. The request waits, without a dialog,
until a passkey is picked in the autofill, then signs in like the button. A browser without conditional mediation gets
no request, and the button still works. The button aborts the waiting request first, since a browser holds one WebAuthn
request at a time, and starts it again when its own ceremony fails.
`{{ include('@PhilIdentityProvider/passkey/_sign_in.html.twig', {conditional: false}) }}` keeps the button alone.

The sign-in options of an anonymous visitor list no credential, so the autofill offers whatever passkeys the browser
holds for the relying party, and no route tells whether an address has a passkey. The password and the sign-in link
stay available in the same form.

## Signals to the passkey provider

The Signal API of WebAuthn tells the passkey provider of the browser — the password manager that keeps the passkeys —
what changed on the site, so that it does not offer a passkey the site no longer accepts or an outdated name.
`passkey/_signals.html.twig` and the controller `passkey-signal` send, on connection:

| Signal | When | What |
|---|---|---|
| `PublicKeyCredential.signalAllAcceptedCredentials()` | Each display of `/account/passkeys`, which follows a removal | The relying party, the user handle and the identifiers of the passkeys that remain, all in base64url. |
| `PublicKeyCredential.signalCurrentUserDetails()` | Each display of `/account/passkeys`; of `/account` after a change of the name, or after a new address was asked for, the address still in use being sent until the new one is confirmed; and of the page that confirms a change of address, followed where the account is signed in; when the account has a passkey | The relying party, the user handle, the address as `name` and the display name, or the address without one, as at registration. |

`Passkeys::signals()` gives these values as a `PasskeySignals`. Each signal is sent only when the browser has its method:
a browser without the Signal API gets no call, and a signal the provider refuses changes nothing on the page. The values
are those of the signed-in account, on its own pages, which are never cached.
