# Configuration

Every option of `phil_identity_provider_apple`, with its default.

```yaml
phil_identity_provider_apple:
    # Registers the bundle's services.
    enabled: true
    # The Services ID of the web sign-in at Apple, its client ID. Required.
    services_id: '%env(APPLE_SERVICES_ID)%'
    # The ID of the team at Apple, ten characters. Required.
    team_id: '%env(APPLE_TEAM_ID)%'
    # The ID of the key that signs the client secret, ten characters. Required.
    key_id: '%env(APPLE_KEY_ID)%'
    # The PEM of the team key (.p8), from Symfony secrets; never the key itself.
    team_key: '%env(APPLE_TEAM_KEY)%'
    # The service of a TeamKeyInterface that signs in a KMS or an HSM, in place of team_key.
    team_key_service: null
    # The scopes asked for, among "name" and "email".
    scopes: [name, email]
    # The seconds Apple's clock may differ from the application's, 0 to 300.
    clock_skew: 60
    # The seconds a sign-in waits for Apple to send the person back, 60 to 3600.
    attempt_lifetime: 600
    # The cache pool, shared by the servers, of Apple's discovery document and keys, of the sign-ins waiting and of the
    # notifications received.
    cache_pool: cache.app
    # The HTTP client Apple is called with, wrapped by phil/safe-http; its own by default.
    http_client: null
    # The PSR-20 clock of the time checks.
    clock: clock
    notifications:
        # Whether the endpoint receives Apple's server-to-server notifications.
        enabled: false
        # The identifiers a notification may be meant for, required when the receiver is on: the primary App ID the
        # Services ID is grouped under.
        audiences: []
        # The seconds a notification may be old, 60 to 2592000; its identifier is kept as long.
        max_age: 86400
        # Whether "consent-revoked" also unlinks the Apple ID from its account.
        unlink_on_consent_revoked: false
        # Whether "account-deleted" also unlinks the Apple ID from its account.
        unlink_on_account_deleted: true
        # The lock factory, on a store shared by the servers, that makes the reservation of a notification atomic.
        lock_factory: lock.factory
```

## The team's key

Exactly one of `team_key` and `team_key_service` is given. `team_key` is meant to be `%env(APPLE_TEAM_KEY)%`, read from
Symfony secrets when a client secret is signed: a value that holds `PRIVATE KEY` — a key pasted into the
configuration — is refused when the container compiles, so that the key never lands in a file under version control
nor in the compiled container. `team_key_service` names a service implementing `TeamKeyInterface`; see
[Extension points](extension-points.md).

## The scopes

`name` and `email` are the only scopes Apple offers the web sign-in. Without `email`, the identity carries no address
and the bundle can neither find an account by it nor create one with it. Without `name`, the `user` field of Apple's
first answer is not read.

## The cache pool

The pool must be shared by the servers: a sign-in started on one may be answered on another, and Apple's keys and the
notifications received must be known to all. `cache.app` on a Redis or a database is enough; a pool local to each
server, such as APCu, breaks the sign-in behind a load balancer.

## The audiences of the notifications

A notification names the identifier it is meant for in its `aud`. Apple registers the endpoint of the notifications
on the primary App ID only, and its documentation shows a bundle identifier in the `aud` (`com.mytest.app`), never a
Services ID: list the primary App ID the Services ID is grouped under, and the Services ID beside it if you will — Apple
says nothing of it, and it does no harm. The list is required when the receiver is on: a guess that missed would
refuse every notification, account deletions included, and leave the sessions open.
