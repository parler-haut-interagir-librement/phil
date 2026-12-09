# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `StepUp` | The service: `options()`, `confirm()`, `isConfirmed()` and `spend()`. |
| `SensitiveAction` | An action to confirm: its name, its parameters, its freshness; its digest. |
| `RelyingParty` | The relying party identifier, the origins and the timeout, checked when built. |
| `StoredCredential` | A passkey the application keeps: its identifier, its public key, its counter, its user handle. |
| `PublicKey` | A passkey's public key, read from COSE or SPKI; verifies signatures. |
| `Algorithm` | ES256, RS256 and EdDSA, by their COSE identifiers. |
| `Confirmation` | A confirmation that held: who, which action, when, with which passkey, synced or not. |
| `Contract\CredentialSource` | The application's passkeys, read and told of each use. |
| `Contract\ChallengeStore` | Where a challenge waits for its answer, taken once. |
| `Contract\ConfirmationStore` | Where confirmations are kept, one for each person and action, and consumed in one step. |
| `Memory\InMemoryStore` | Both stores in memory, for tests and single-person processes. |
| `Symfony\SessionStore` | Both stores in the Symfony session. |
| `Symfony\LockedStore` | A shared store put under a symfony/lock lock for each person and action. |
| `Symfony\PasskeyConfirmationVoter` | `PASSKEY_CONFIRMED` on a `SensitiveAction`, with a request for re-authentication when denied. |
| `Symfony\AuthenticationProofs` | Records a confirmation as authentication proofs of the token. |
| `Exception\StepUpException` | What every exception of the package implements. |
| `Exception\Refused` | A confirmation that does not hold: `step_up.refused` or `step_up.expired`. |
| `Exception\NoPasskey` | The person has no passkey to confirm with. |
| `Exception\MalformedInput` | Bytes that cannot be read as what they claim to be. |

The classes under `Internal` are internal: the reading of base64url, CBOR, the browser's answer, the client data and
the authenticator data.
