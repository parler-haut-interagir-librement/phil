# Configuration

Every option of `phil_identity_provider_google`, with its default.

```yaml
phil_identity_provider_google:
    enabled: true
    client_id: ~                    # required
    client_secret: ~                # required
    hosted_domains: []
    profile: false
    prompt: select_account
    clock_skew: 60
    attempt_lifetime: 600
    cache_pool: cache.app
    http_client: ~
    clock: clock
    risc:
        enabled: false
        audiences: []
        max_age: 604800
        hold_hijacked: true
        holds_pool: ~
        lock_factory: lock.factory
```

| Option | Default | What it does |
|---|---|---|
| `enabled` | `true` | Registers the bundle's services. |
| `client_id` | required | The client ID of the application at Google, such as `1234-abc.apps.googleusercontent.com`. |
| `client_secret` | required | Its client secret, read from Symfony secrets: `'%env(GOOGLE_CLIENT_SECRET)%'`. It is sent to Google's token endpoint by HTTP Basic, and nowhere else. |
| `hosted_domains` | `[]` | The Google Workspace domains accepted, in lowercase. Empty, any Google account signs in, consumer accounts included. With domains, an account whose `hd` claim is not one of them is refused; the `hd` parameter of the authorization request is the domain, or `*` for several, which only narrows Google's account chooser. |
| `profile` | `false` | Whether the person's name is asked for, with the scope `profile`, and handed to the bundle. Only the address is asked for by default. |
| `prompt` | `select_account` | The `prompt` sent to Google: `none`, `consent`, `select_account`, or `default` to send none. |
| `clock_skew` | `60` | The seconds Google's clock may differ from the application's, 0 to 300, for the times of the ID token. |
| `attempt_lifetime` | `600` | The seconds a sign-in waits for Google to send the person back, 60 to 3600. |
| `cache_pool` | `cache.app` | The cache pool of Google's discovery documents and keys, and of the identifiers of the security events received. |
| `http_client` | none | The HTTP client Google is called with; phil/safe-http wraps it. phil/safe-http's own by default. |
| `clock` | `clock` | The PSR-20 clock of the time checks. |
| `risc.enabled` | `false` | Whether the endpoint receives Google's security events; it answers 404 otherwise. |
| `risc.audiences` | `[]` | The client IDs the events may be meant for; the client ID by default. |
| `risc.max_age` | `604800` | The seconds a security event token may be old, 60 to 30 days; its identifier is kept as long to refuse a replay. |
| `risc.hold_hijacked` | `true` | Whether a Google account disabled as hijacked may not sign in until Google enables it again. |
| `risc.holds_pool` | the cache pool | The PSR-6 pool of the held accounts. It must keep what it is given: see [Cross-Account Protection](risc.md#held-accounts). |
| `risc.lock_factory` | `lock.factory` | The lock factory that makes the reservation of a token atomic. Its store, like the cache pool, must be shared by the application's servers: see [Cross-Account Protection](risc.md#what-the-endpoint-checks). |

## What is cached

| Entry | Lifetime |
|---|---|
| Google's discovery document | 24 hours |
| The configuration document of Cross-Account Protection | 24 hours |
| Google's keys | As long as Google's `Cache-Control` says, 30 days at most, one hour when it says nothing; fetched again when a token names a key the cache does not hold, at most once a minute |
| The last copy of Google's keys | 24 hours past the end of their freshness: served while Google cannot be read, see [below](#when-google-cannot-be-read) |
| The last copy of each discovery document | 24 hours past the end of its freshness: served while Google cannot be read, see [below](#when-google-cannot-be-read) |
| The identifier of a security event token received | `risc.max_age` |
| A held account | Until Google enables it again |

## When Google cannot be read

Google's keys are kept twice: once for as long as Google says they are fresh, and once more as a last copy. When the
keys must be read again and Google cannot be — an outage, a network cut, an answer that is not a set of keys —, the
last copy is served in their place, for at most 24 hours after the end of their freshness, never beyond. A copy served
is cached for a minute at most, so that Google is tried again once a minute, and the refetch for a key the copy does
not hold waits that minute too. Each time, a warning is logged and `SigningKeysServedStale` dispatched (see
[extension points](extension-points.md#when-googles-keys-are-served-stale)). This holds for the keys of the sign-in
and for those of the security events alike, `StaleSigningKeys` wrapping the cache pool of both verifiers.

A key Google rotated in during the outage is not in the copy: the tokens it signs are refused until Google answers
again, as before. Past the 24 hours, a sign-in fails and the endpoint of security events answers `503`, as when no copy
was kept.

Google's discovery document, and the configuration document of Cross-Account Protection, are kept the same way by
`StaleDiscoveryDocument`, which wraps the cache pool of both of Symfony's `OidcDiscovery`: without it, the keys' copy
would be of no use once the document that names their address could not be read again. A document is kept once
`OidcDiscovery` has checked it — its issuer, its endpoints over HTTPS — and saved it; when it must be read again and
Google cannot be — an outage, a network cut, a document `OidcDiscovery` refuses —, the last copy is served for at most
24 hours after the end of its day of freshness, cached a minute at a time, and `OidcDiscovery` checks its issuer again
as it reads it. Each time, a warning is logged and `DiscoveryDocumentServedStale` dispatched (see
[extension points](extension-points.md#when-a-discovery-document-is-served-stale)).

