# Authenticator application and recovery codes

## The authenticator application

The module `totp` lets an account add an authenticator application, which computes time-based one-time passwords
(RFC 6238): HMAC-SHA-1 of the number of 30-second periods since the epoch, six digits.

`/account/two-factor`, after a recent proof, generates a secret of 160 bits and shows its `otpauth://` address — the
link an application on the same device opens, the content of a QR code — and the secret in base32 for typing by hand.
The secret is always encrypted by the KeyManagement component under `secrets.kms_key`, the account bound to it as
additional authenticated data: the module refuses to start without the key. It
counts for nothing until a first code confirms it. A code is accepted within `totp.window` periods before and after the
current one, and once: the counter it matched is kept, and the same code, or an older one, never verifies again. Every
counter of the window is computed, so that the time taken says nothing of which one matched. The counter is read again,
and held, before it is saved: of two requests presenting the same code at the same time, only one is accepted.

## Secrets kept in clear by an earlier version

Before 0.8, `secrets.allow_plaintext_secrets: true` kept the secrets in clear. Such a secret now opens no code, since
anyone who could write the row would choose the codes: once `secrets.kms_key` is set, run
`bin/console phil:identity-provider:seal-totp-secrets` right after the upgrade, which encrypts them, each read again
and held so that an enrolment meanwhile stays as it is. A second run finds nothing left. Until then, the accounts
concerned sign in with a recovery code or a passkey.

The key comes from the KeyManagement component, for instance a local key kept in the secrets vault:

```yaml
# config/packages/key_management.yaml, the key made by
#   php -r 'echo sodium_bin2base64(sodium_crypto_aead_xchacha20poly1305_ietf_keygen(), SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);'
# and kept by bin/console secrets:set IDENTITY_KMS_KEY
key_management: 'sodium://?keys[identity]=%env(IDENTITY_KMS_KEY)%'

# config/packages/phil_identity_provider.yaml
phil_identity_provider:
    secrets: { kms_key: identity }
```

## Recovery codes

With the module `recovery_codes`, confirming the application generates ten codes of ten characters from an alphabet
without look-alikes, shown once as `XXXXX-XXXXX`. They are kept as HMAC-SHA-256 under a key derived from `secret`; a
code is read without case, spaces or dashes, compared in constant time, and used once — once even by two requests at
the same time, the codes being read again and held before one is crossed out. New codes replace the old ones.
Turning the application off removes them.

## The second step

When an account has a confirmed authenticator application, `SecondFactorListener` sends every request to `/two-factor`
until the token holds a strong proof — `otp`, `sms`, `hwk`, `swk` or `mfa` —, whatever the first method was: a password,
a sign-in link, a federated provider. The challenge page offers a code of the application, a recovery code and a passkey
of the account. `OneTimeCodeAuthenticator` takes the code, authenticates the same account again with the proof `otp`,
which Symfony Security 8.2 adds to the proofs the token already holds, and sends the person where they were going. Only
routes named exactly stay reachable — the challenge, the code it posts, the sign-in with a passkey, the logout a client
of OpenID Connect asks for, and those of `open_routes` such as the logout route —, so that the person can sign out; no
prefix opens a route, not even the underscore of the profiler's, which an application lists in `open_routes` in
development if it wants the toolbar.

The listener runs at the priority 6, before the steps other packages require of a member: the acceptance page of
`phil/terms-bundle`, from 0.7.0, comes after the second factor. A listener of the application that sends the person to a
page of its own runs below 6 and leaves alone `SecondFactorListener::OPEN_ROUTES`; otherwise the two send the person to
each other for ever.

A request that signs in on its own, by a remember-me cookie or by HTTP Basic, is sent to the challenge at once, before
the page it asked for. HTTP Basic without a session never gets past the second step: keep it for accounts without an
application.

Wrong codes are counted on the account, whatever the session or the network, and the password does not clear the count.
From `totp.lockout.threshold` in a row, 10 by default, no code of the application nor recovery code is read for
`totp.lockout.base` seconds, a minute, a wait that doubles at each further wrong code up to `totp.lockout.max`, an hour.
The first wait sends an email, `AccountMailer::sendCodesLocked()`: someone who knows the password is trying. A right
code clears the count; a passkey signs in meanwhile. `identity.second_factor.failed` and `identity.second_factor.locked`
are journaled.

The firewall's `login_throttling` applies to `OneTimeCodeAuthenticator` like to any authenticator.
