# Installation

## Requirements

- PHP 8.5 or later, with `ext-mbstring` and `ext-sodium`;
- Symfony 8.2.2;
- phil/identity-provider-bundle, with its module `external` on and Symfony Security configured as its installation
  guide says.

## The application at X

In the [X developer console](https://console.x.com), create an app, then under **User authentication settings**:

- **Type of App**: **Web App**, a confidential client;
- **Callback URI**: the bundle's callback, `https://example.com/login/with/x/callback`, to the character;
- **Request email from users**: on, with the addresses of the privacy policy and of the terms of service that X then
  asks for.

The scopes are `users.read`, `tweet.read` and `users.email`. X requires `tweet.read` to read who signed in; the
package reads no post.

X's codes end 30 seconds after they are given: the callback exchanges the code at once, and a page that waits before
it loses the sign-in.

## The package

```sh
composer require phil/identity-provider-x-bundle
php bin/console secrets:set X_CLIENT_SECRET
```

With Symfony Flex, the recipe registers the bundle, writes `config/packages/phil_identity_provider_x.yaml` and adds
`X_CLIENT_ID` to `.env`. Without it:

```php
// config/bundles.php
return [
    // ...
    Phil\IdentityProviderBundle\PhilIdentityProviderBundle::class => ['all' => true],
    Phil\IdentityProviderXBundle\PhilIdentityProviderXBundle::class => ['all' => true],
];
```

```yaml
# config/packages/phil_identity_provider_x.yaml
phil_identity_provider_x:
    client_id: '%env(X_CLIENT_ID)%'
    client_secret: '%env(X_CLIENT_SECRET)%'
```

The package adds no route: the sign-in uses the bundle's `/login/with/x` and `/login/with/x/callback`.

## With phil/browser-security-bundle

An application whose redirects out are listed adds the host the person is sent to:

```yaml
# config/packages/phil_browser_security.yaml
phil_browser_security:
    external_redirects:
        allow: ['x.com']
```

## Worker mode

The services keep nothing from one request to the next: `kernel.reset` empties what a request read.
