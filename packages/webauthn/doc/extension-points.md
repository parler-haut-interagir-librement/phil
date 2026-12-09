# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Find the passkey that answers | Look it up by the credential identifier, then give its `PublicKey` and counter to `Verifier::verifyAssertion()` |
| Store a passkey in either form | Keep its COSE key for `PublicKey::fromCose()`, or the browser's SubjectPublicKeyInfo for `PublicKey::fromSpki()` |
| Trust the make of an authenticator | Read the attestation statement beside `Verifier::verifyRegistration()`, which leaves it to the caller |
| Accept a touch without a PIN or a biometric | Build the `Verifier` with `requireUserVerification: false` |
| Record the proofs of a sign-in | Take `VerifiedAssertion::keyMethod()`, and `mfa` when `userVerified` is true |
| Catch every failure at once | Catch `Exception\WebauthnException` |
