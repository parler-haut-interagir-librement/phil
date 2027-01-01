# Installation

## Requirements

- PHP 8.5 or later, with `ext-mbstring` and `ext-sodium`;
- Symfony 8.2.2;
- phil/identity-provider-bundle, with its module `external` on and Symfony Security configured as its installation
  guide says.

## The application at Facebook

In [Meta for Developers](https://developers.facebook.com/apps), create an app with **Facebook Login**:

- **Valid OAuth Redirect URIs**: the bundle's callback, `https://example.com/login/with/facebook/callback`, to the
  character, with the strict mode Facebook requires;
- the permission `email`, next to `public_profile`;
- the app published, without which only the people of its own team sign in.

The client ID is the **App ID**, the client secret the **App secret**. Turn on **Require App Secret**: the package
proves every call with it.

Facebook documents its token endpoint as a `GET` whose address holds the app secret, and the profile's as one that
holds the access token. The package's messages never hold an address, and it makes its own HTTP client, without a
logger: the client of an application would write both to its log and its profiler.

## The package

```sh
composer require phil/identity-provider-facebook-bundle
php bin/console secrets:set FACEBOOK_CLIENT_SECRET
```

With Symfony Flex, the recipe registers the bundle, writes `config/packages/phil_identity_provider_facebook.yaml` and
adds `FACEBOOK_CLIENT_ID` to `.env`. Without it:

```php
// config/bundles.php
return [
    // ...
    Phil\IdentityProviderBundle\PhilIdentityProviderBundle::class => ['all' => true],
    Phil\IdentityProviderFacebookBundle\PhilIdentityProviderFacebookBundle::class => ['all' => true],
];
```

```yaml
# config/packages/phil_identity_provider_facebook.yaml
phil_identity_provider_facebook:
    client_id: '%env(FACEBOOK_CLIENT_ID)%'
    client_secret: '%env(FACEBOOK_CLIENT_SECRET)%'
```

The package adds no route: the sign-in uses the bundle's `/login/with/facebook` and `/login/with/facebook/callback`.

## With phil/browser-security-bundle

An application whose redirects out are listed adds the host the person is sent to:

```yaml
# config/packages/phil_browser_security.yaml
phil_browser_security:
    external_redirects:
        allow: ['www.facebook.com']
```

## Worker mode

The services keep nothing from one request to the next: `kernel.reset` empties what a request read.
