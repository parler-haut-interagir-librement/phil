# Security

## What is verified

`Verifier::verifyAssertion()` reads the client data and the authenticator data, then checks, in order:

1. The authenticator data carries no attested credential data: an assertion has none.
2. The client data is of type `webauthn.get`, answers the challenge, compared in constant time, and comes from one of
   the origins given, not from a cross-origin frame. A `crossOrigin` member other than `false` counts as one, and so
   does a `topOrigin` member, whatever its value.
3. The authenticator data is for the SHA-256 hash of the relying party identifier, compared in constant time.
4. The user was present, and verified unless the `Verifier` was built with `requireUserVerification: false`. A passkey
   that says it is backed up (the flag BS) says too that it is eligible for backup (BE).
5. The signature of the passkey's key holds over the authenticator data followed by the SHA-256 hash of the client
   data.
6. The backup eligibility is the one of the registration, when the caller gives it: it never changes.
7. A counter that moves forward when the authenticator or the stored passkey keeps one: a counter that stays or goes
   back betrays a cloned authenticator.

`Verifier::verifyRegistration()` checks the second to fourth points for a `webauthn.create`, then that the
authenticator data carries a credential whose COSE key reads as a `PublicKey`. The attestation statement is the
caller's to read, according to its policy.

## The keys

`PublicKey` reads three kinds of keys: P-256 with ES256, RSA of at least 2048 bits with RS256, and Ed25519 with EdDSA.
Every other curve, size or algorithm is refused. A P-256 point off the curve is refused by OpenSSL when the key is
read. A stored key longer than 2048 bytes is refused before it is read.

## The bounds

- CBOR is read with definite lengths only, every length checked against the bytes left, eight levels and 1024 items
  at most, no tag, no float, no duplicate key, no text key PHP would turn into an integer.
- The authenticator data holds 37 to 4096 bytes, a credential identifier 1 to 1023 bytes, and nothing after its last
  part.
- The client data holds at most 4096 bytes and four levels of JSON.
- Base64url has one spelling for each value: no padding, no white space, unused bits at zero.

## The limits

- A caller that does not give the backup eligibility it stored gets no check of its change: `verifyAssertion()` cannot
  tell. Keep `AuthenticatorData::BACKUP_ELIGIBLE` at registration.
- Options, challenges and their single use, the lookup of a passkey by its identifier and the user handle are the
  caller's: a challenge that can be answered twice is a replay the library cannot see.
- The messages of the exceptions are for logs. A page shows one refusal, whatever failed.
- No attestation statement is read: a package that trusts the make of an authenticator reads it itself.
