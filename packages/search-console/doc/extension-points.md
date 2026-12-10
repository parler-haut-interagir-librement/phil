# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Keep the tokens elsewhere, refreshed by another service | Implement `Contract\AccessTokenProviderInterface` |
| Prove the application's right to read another way | Implement `Contract\TokenGrantInterface` and pass it to `GoogleTokens` |
| Read through a proxy, a retry or a recorder of the tests | Pass it as the transport of the `SafeHttpClient`: phil/safe-http still guards it |
| Change what one request may cost | Pass other `Limits` to the `SafeHttpClient` |
| Read the time from the application's clock | Pass a `Psr\Clock\ClockInterface` to `GoogleTokens` |
| Store the rows and schedule the copies | The application's own: the client keeps nothing |

What stays closed: the client, the values and the exceptions are final, and the addresses of Google's API are fixed.
