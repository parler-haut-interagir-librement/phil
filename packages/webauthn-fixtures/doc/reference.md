# Reference

Every public type of the package, with its role. All are final classes, made for tests.

| Type | Role |
|---|---|
| `Authenticator` | A key of one algorithm — `Authenticator::ES256`, `RS256` or `EdDSA`, or an enum backed by its COSE identifier such as `Phil\Webauthn\Algorithm` —, shared, made once per algorithm and process, or its own with `shared: false`. `cose()` and `spki()` write its public key; `sign()` signs bytes; `assert()` answers a sign-in as `PublicKeyCredential.toJSON()` writes it, and gives its JSON, its client data and its authenticator data. Every part of the answer has an argument: the credential identifier, the relying party, the flags, the counter, members of the client data, the user handle, the extensions, and a callable that changes the decoded answer before it is written. `encode()` writes base64url without padding; `der()` reads a PEM key as DER. |
| `Device` | A P-256 passkey of its own, with its relying party, origin, credential identifier (`credentialId`, 16 random bytes by default), counter (`counter`) and flags. `register()` and `registerAttested()` answer a registration, the second with an attestation statement made by a closure from the bytes it signs and the device; `sign()` answers a sign-in, with or without a user handle; `assertion()` gives the raw client data, authenticator data and signature. Each sign-in moves the counter forward, unless `counts` is false. `coseKey()`, `authenticatorData()`, `clientData()` and `signature()` give the parts. |
| `CborEncoder` | `encode()` writes PHP values as CBOR: integers, texts, lists, maps, booleans, null, and byte strings wrapped by `bytes()`. Every header takes its shortest form. |
| `CborWriter` | Writes items one by one: `int()`, `bytes()`, `text()`, `array()` of encoded items, `map()` of integer or text keys, and `head()` for a header alone. Items nest by concatenation, so that a test writes a count that lies or a length past the end. |
| `W3cExample` | A registration and a sign-in from the [test vectors of WebAuthn Level 3](https://www.w3.org/TR/2026/REC-webauthn-3-20260825/#sctn-test-vectors), for `W3cExample::RP_ID` and `W3cExample::ORIGIN`: the challenges in base64url, the rest in raw bytes. `all()` gives the fifteen by name, such as `none-es256`; `attestationRoot()` the certificate, in DER, their attestations chain to. Some do not verify the user, and every counter is zero. |

## Defaults

| Part | `Authenticator::assert()` | `Device` |
|---|---|---|
| Relying party | `example.com` | `example.com` |
| Origin | `https://example.com` | `https://example.com` |
| Credential identifier | `credential-1` | 16 random bytes |
| Flags | `0x05`: user present and verified | `0x05`; a registration adds `0x40`, attested credential data |
| Counter | `1` | `0`, then one more at each sign-in |
| User handle | `user-1` | none, unless given to `sign()` |
