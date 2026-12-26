# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `StepUp` | The service: `options()`, `confirm()`, `isConfirmed()` and `spend()`. |
| `SensitiveAction` | An action to confirm: its name, its parameters, its freshness; its digest. |
| `RelyingParty` | The relying party identifier, the origins and the timeout, checked when built. |
| `StoredCredential` | A passkey the application keeps: its identifier, its public key, its counter, its user handle, its backup eligibility. |
| `Confirmation` | A confirmation that held: who, which action, when, with which passkey, synced or not. |
| `Contract\CredentialSource` | The application's passkeys, read and told of each use. |
| `Contract\ChallengeStore` | Where a challenge waits for its answer, taken once. |
| `Contract\ConfirmationStore` | Where confirmations are kept, one for each person and action, and consumed in one step. |
| `Contract\StoreScope` | What keeps apart the sign-ins of one person in a store every session shares. |
| `Memory\InMemoryStore` | Both stores in memory, for tests and single-person processes. |
| `Symfony\SessionStore` | Both stores in the Symfony session. |
| `Symfony\SessionScope` | A `StoreScope` made of a random secret kept in the Symfony session. |
| `Symfony\LockedStore` | A shared store put under a symfony/lock lock for each person and action. |
| `Cache\CacheStore` | Both stores in a PSR-6 cache pool shared by every server. |
| `Symfony\PasskeyConfirmationVoter` | `PASSKEY_CONFIRMED` on a `SensitiveAction`, with a request for re-authentication when denied. |
| `Symfony\AuthenticationProofs` | Records a confirmation as authentication proofs of the token. |
| `Exception\StepUpException` | What every exception of the package implements. |
| `Exception\Refused` | A confirmation that does not hold: `step_up.refused` or `step_up.expired`. |
| `Exception\NoPasskey` | The person has no passkey to confirm with. |

`Internal\AssertionResponse` is internal: the reading of the browser's answer. The public key of a
`StoredCredential`, `Phil\Webauthn\PublicKey`, and the readers and checks of the answer are phil/webauthn's; its
`Exception\MalformedInput` reaches the application only from `PublicKey::fromCose()` and `PublicKey::fromSpki()`.
