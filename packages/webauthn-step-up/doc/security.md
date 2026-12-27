# Security

## What `confirm()` verifies

In order, stopping at the first failure:

1. The challenge was issued by `options()` for this person and this action, is taken once, and is no older than the
   relying party's timeout. A challenge whose time is in the future is refused too.
2. The answer reads: JSON of at most 16 KiB and four levels, members in canonical unpadded base64url, a credential
   identifier of 1 to 1023 bytes given the same in `id` and `rawId`, a signature of 1 to 1024 bytes.
3. The passkey is one of the person's, compared in constant time.
4. When the answer and the stored passkey both have a user handle, they are the same.
5. The client data is JSON of at most 4 KiB and the authenticator data holds 37 to 4096 bytes, carries no attested
   credential, and its extensions, when the flag says so, are one CBOR item that fills the rest.
6. The client data is of type `webauthn.get`, signs the challenge issued, comes from one of the relying party's origins,
   compared character by character, and not from a cross-origin frame, which a `topOrigin` betrays too.
7. The first 32 bytes of the authenticator data are the SHA-256 of the relying party identifier.
8. The user was present and verified: a touch without a PIN, a fingerprint or a face is refused. A passkey that says it
   is backed up says too that it is eligible for backup, and its eligibility is the one the application kept,
   unless it says with null that it does not know it.
9. The signature holds over the authenticator data and the SHA-256 of the client data.
10. When the authenticator keeps a counter, it moved forward since the last use: a counter that stays or goes back may
    be a cloned authenticator.

Steps 5 to 10 are phil/webauthn's `Verifier`, the same checks as `phil/identity-provider-bundle`'s sign-in.
Every failure from step 2 on is the same `Refused` with the reason `step_up.refused`, so that a page tells nothing
an attacker could use. A failure at step 1 is `step_up.expired`.

## Bound to an action

The challenge is 16 random bytes followed by the SHA-256 of the action's name and parameters, domain-separated by
the package's name. It is stored under a digest of the person and the action, and the answer must sign exactly that
challenge: a confirmation of one action cannot be spent on another, nor on the same action with other parameters,
nor by another person. WebAuthn's `txAuthSimple` extension, meant for this, is no longer offered by browsers; the
digest in the challenge does its work.

## The keys

`Phil\Webauthn\PublicKey` reads three kinds of keys: P-256 with ES256, RSA of at least 2048 bits with RS256, and
Ed25519 with EdDSA. Every other curve, size or algorithm is refused. A P-256 point off the curve is refused by OpenSSL
when the key is read. A stored key longer than 2048 bytes is refused before it is read. CBOR is read with definite
lengths only, every length checked against the bytes left, eight levels and 1024 items at most, no tag, no float, no
duplicate key. These readers and the checks of the answer are phil/webauthn's, shared with
`phil/identity-provider-bundle`; its [security notes](https://github.com/parler-haut-interagir-librement/webauthn/blob/main/doc/security.md)
give their bounds.

## The limits

- The package verifies assertions only. Registering passkeys, and checking their attestation, is the application's
  or its WebAuthn library's.
- Two requests that spend the same confirmation at the same instant may both see it in a session whose handler does
  not lock it, such as `RedisSessionHandler`. A store shared by every server, such as `Cache\CacheStore`, under
  `Symfony\LockedStore`, or a store with an atomic `consume()` of its own, gives it to one of them only.
- A store shared by every session must keep them apart: `Cache\CacheStore` does so by its `Contract\StoreScope`. A store
  of your own, in a database for example, puts what identifies the sign-in in its key as well; otherwise a confirmation
  serves every session of the person, and outlives their signing out.
- The package keeps no rate limit: a person who fails to confirm can ask again, as they could sign in again. A site
  that wants one puts a Symfony rate limiter before its confirmation route.
- The application reads the request body with a bound of its own; the package refuses an answer over 16 KiB, but only
  once it has it in memory.
