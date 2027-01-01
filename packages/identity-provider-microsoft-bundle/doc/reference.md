# Reference

Every public type of the package, under `Phil\IdentityProviderMicrosoftBundle`. Each service has the name of its class.

| Type | Role |
|---|---|
| `Application\MicrosoftSettings` | The name, label and endpoints of Microsoft, and the settings of the sign-in. |
| `Application\MicrosoftSignIn` | The authorization code flow: `start()` gives the address and the state, `finish()` the identity. |
| `Application\MicrosoftRedirect` | The address the person is sent to, and the state it carries. |
| `Application\MicrosoftClaims` | What Microsoft says of a person, mapped to the bundle's `ExternalIdentity`. |
| `Application\SignInAttempts` | The sign-ins waiting in the session, five at most, each taken once. |
| `Application\SignInAttempt` | One of them. |
| `Application\Contract\SigningKeyIssuers` | The port that says whom a key signs for. |
| `Infrastructure\Cache\MicrosoftSigningKeys` | The cache of the key set given to Symfony's verifier, which also answers for the issuer of each key. |
| `Infrastructure\Http\SafeHttpTransport` | Symfony's `HttpClientInterface` over phil/safe-http. |
| `Infrastructure\Http\SafeHttpResponse` | An answer read by phil/safe-http. |
| `Infrastructure\Http\ReadChunk` | Its chunks, as Symfony's contract gives them. |
| `Infrastructure\Federation\MicrosoftProvider` | The bundle's `ExternalProvider`, tagged `phil_identity_provider.external_provider`. |
| `Infrastructure\DependencyInjection\MicrosoftServices` | The services, from the configuration. |
| `PhilIdentityProviderMicrosoftBundle` | The bundle and its configuration tree. |
