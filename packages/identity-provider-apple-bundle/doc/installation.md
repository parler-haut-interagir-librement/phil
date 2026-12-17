# Installation

## Requirements

- PHP 8.5 or later, with `ext-mbstring`, `ext-openssl` and `ext-sodium`;
- Symfony 8.2.2;
- phil/identity-provider-bundle, with its module `external` on and Symfony Security configured as its installation
  guide says;
- a cache pool shared by the servers, which keeps Apple's keys, the sign-ins waiting for Apple's answer and the
  notifications received, and a lock store shared by them when the notifications are received;
- `web-token/jwt-library`, required by this package: it checks the signatures of Apple's tokens.

## The identifiers at Apple

In the Apple Developer account, under **Certificates, Identifiers & Profiles**:

1. an **App ID** with the capability **Sign in with Apple**;
2. a **Services ID**, the client ID of the web sign-in, such as `com.example.web`, with **Sign in with Apple**
   configured: the primary App ID, the domain of the application, and the **Return URL**, the bundle's callback
   `https://example.com/login/with/apple/callback` as the router generates it — the address must match to the
   character, and Apple accepts only `https://`;
3. a **key** with **Sign in with Apple** enabled for the App ID: Apple gives its key ID, ten characters, and lets the
   `.p8` file be downloaded once.

The team ID, ten characters too, is shown at the top of the account. On the primary App ID — Apple registers it there
only, one per group of apps and key —, the **Server-to-Server Notification Endpoint** is the address of the
[notifications](notifications.md) receiver, when it is on; that App ID goes in `notifications.audiences`.

Keep the identifiers in the environment and the key in Symfony secrets:

```sh
php bin/console secrets:set APPLE_TEAM_KEY AuthKey_FGHIJ67890.p8
```

The key never goes in a configuration file: a `team_key` whose value holds `PRIVATE KEY` is refused when the
container compiles. A key that must stay in a KMS or an HSM is given as a service instead; see
[Extension points](extension-points.md).

## The package

```sh
composer require phil/identity-provider-apple-bundle
```

With Symfony Flex, the recipe registers the bundle, writes `config/packages/phil_identity_provider_apple.yaml` and
`config/routes/phil_identity_provider_apple.yaml`, and adds `APPLE_SERVICES_ID`, `APPLE_TEAM_ID` and `APPLE_KEY_ID` to
`.env`. Without it, register the bundle and write the configuration:

```php
// config/bundles.php
return [
    // ...
    Phil\IdentityProviderBundle\PhilIdentityProviderBundle::class => ['all' => true],
    Phil\IdentityProviderAppleBundle\PhilIdentityProviderAppleBundle::class => ['all' => true],
];
```

```yaml
# config/packages/phil_identity_provider_apple.yaml
phil_identity_provider_apple:
    services_id: '%env(APPLE_SERVICES_ID)%'
    team_id: '%env(APPLE_TEAM_ID)%'
    key_id: '%env(APPLE_KEY_ID)%'
    team_key: '%env(APPLE_TEAM_KEY)%'
```

The bundle's module `external` must be on:

```yaml
# config/packages/phil_identity_provider.yaml
phil_identity_provider:
    modules:
        external: true
```

## The routes

The sign-in uses the bundle's routes: `/login/with/apple` and `/login/with/apple/callback`, which accepts the `POST`
Apple answers with. The package adds one route of its own, the endpoint of the [notifications](notifications.md), which
answers only when `notifications.enabled` is on:

```yaml
# config/routes/phil_identity_provider_apple.yaml
phil_identity_provider_apple:
    resource: '@PhilIdentityProviderAppleBundle/config/routes.php'
    prefix: /identity/apple
```

## The firewall

The bundle's `ExternalAuthenticator` answers the callback; it is already among the firewall's custom authenticators
when the bundle is installed. The notifications endpoint is called by Apple, without a session: leave it to anonymous
access.

```yaml
# config/packages/security.yaml
security:
    access_control:
        - { path: ^/identity/apple/notifications$, roles: PUBLIC_ACCESS }
```

Apple's answer is a `POST` from its own site: the session cookie, `SameSite=Lax` by default, does not come with it.
The sign-in does not need it — its attempt is kept in the cache pool and bound to the browser by the package's cookie,
`SameSite=None` —, but a person already signed in who links Apple arrives at the callback without their session; see
[Linking accounts](linking.md#linking-and-unlinking).

## Worker mode

The services keep nothing from one request to the next: the discovery document read in a request is forgotten by
`kernel.reset`, and the HTTP client forgets the addresses it resolved. The document, the keys and the attempts stay in
the cache pool; the team's key is read again at each signature.
