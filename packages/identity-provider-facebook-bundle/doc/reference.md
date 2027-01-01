# Reference

Every public type of the package, under `Phil\IdentityProviderFacebookBundle`. Each service has the name of its class.

| Type | Role |
|---|---|
| `Application\FacebookSettings` | The name, label and endpoints of Facebook, and the settings of the sign-in. |
| `Application\FacebookSignIn` | The authorization code flow: `start()` gives the address and the state, `finish()` the identity. |
| `Application\FacebookRedirect` | The address the person is sent to, and the state it carries. |
| `Application\FacebookProfile` | What Facebook says of a person, mapped to the bundle's `ExternalIdentity`. |
| `Application\SignInAttempts` | The sign-ins waiting in the session, five at most, each taken once. |
| `Application\SignInAttempt` | One of them. |
| `Application\Contract\FacebookApi` | The port of the two calls to Facebook. |
| `Application\Exception\FacebookUnreachable` | Facebook could not be read, or refused a call. |
| `Infrastructure\Http\SafeFacebookApi` | The two calls over phil/safe-http. |
| `Infrastructure\Federation\FacebookProvider` | The bundle's `ExternalProvider`, tagged `phil_identity_provider.external_provider`. |
| `Infrastructure\DependencyInjection\FacebookServices` | The services, from the configuration. |
| `PhilIdentityProviderFacebookBundle` | The bundle and its configuration tree. |
