# Reference

Every public type of the package, under `Phil\IdentityProviderXBundle`. Each service has the name of its class.

| Type | Role |
|---|---|
| `Application\XSettings` | The name, label and endpoints of X, and the settings of the sign-in. |
| `Application\XSignIn` | The authorization code flow: `start()` gives the address and the state, `finish()` the identity. |
| `Application\XRedirect` | The address the person is sent to, and the state it carries. |
| `Application\XProfile` | What X says of a person, mapped to the bundle's `ExternalIdentity`. |
| `Application\SignInAttempts` | The sign-ins waiting in the session, five at most, each taken once. |
| `Application\SignInAttempt` | One of them. |
| `Application\Contract\XApi` | The port of the two calls to X. |
| `Application\Exception\XUnreachable` | X could not be read, or refused a call. |
| `Infrastructure\Http\SafeXApi` | The two calls over phil/safe-http. |
| `Infrastructure\Federation\XProvider` | The bundle's `ExternalProvider`, tagged `phil_identity_provider.external_provider`. |
| `Infrastructure\DependencyInjection\XServices` | The services, from the configuration. |
| `PhilIdentityProviderXBundle` | The bundle and its configuration tree. |
