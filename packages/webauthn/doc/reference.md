# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Verifier` | The checks of a registration and of a sign-in for one relying party identifier and its origins. |
| `VerifiedAssertion` | What a sign-in proved: the counter, user verification, backup, and the RFC 8176 method of the key. |
| `PublicKey` | A passkey's public key, read from COSE or SPKI; verifies signatures. |
| `Algorithm` | ES256, RS256 and EdDSA, by their COSE identifiers. |
| `AuthenticatorData` | The authenticator data: the hash of the relying party identifier, the flags, the counter, the credential. |
| `ClientData` | The client data: the ceremony, the challenge, the origin, a cross-origin frame. |
| `Cbor` | The part of CBOR WebAuthn uses, read with bounds. |
| `Base64Url` | Base64url without padding, read strictly. |
| `Exception\WebauthnException` | What every exception of the package implements. |
| `Exception\MalformedInput` | Bytes that cannot be read as what they claim to be. |
| `Exception\VerificationFailed` | A response that was read but does not hold. |

`Der` is internal: the few DER encodings a public key needs to reach OpenSSL.
