# Reference

Every public type of the package, under `Phil\IdentityProviderDiscordBundle`. Each service has the name of its class.

| Type | Role |
|---|---|
| `Application\DiscordSettings` | The name, label and endpoints of Discord, and the settings of the sign-in. |
| `Application\DiscordSignIn` | The authorization code flow: `start()` gives the address and the state, `finish()` the identity. |
| `Application\DiscordRedirect` | The address the person is sent to, and the state it carries. |
| `Application\DiscordProfile` | What Discord says of a person, mapped to the bundle's `ExternalIdentity`. |
| `Application\SignInAttempts` | The sign-ins waiting in the session, five at most, each taken once. |
| `Application\SignInAttempt` | One of them. |
| `Application\Contract\DiscordApi` | The port of the two calls to Discord. |
| `Application\Exception\DiscordUnreachable` | Discord could not be read, or refused a call. |
| `Infrastructure\Http\SafeDiscordApi` | The two calls over phil/safe-http. |
| `Infrastructure\Federation\DiscordProvider` | The bundle's `ExternalProvider`, tagged `phil_identity_provider.external_provider`. |
| `Infrastructure\DependencyInjection\DiscordServices` | The services, from the configuration. |
| `PhilIdentityProviderDiscordBundle` | The bundle and its configuration tree. |
