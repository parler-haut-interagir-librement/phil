# Installation

## Requirements

- PHP 8.5 or later, with `ext-mbstring`, `ext-openssl` and `ext-sodium`;
- Symfony 8.2.2;
- phil/identity-provider-bundle, with its module `external` on and Symfony Security configured as its installation
  guide says.

## The application at Microsoft

In the [Microsoft Entra admin center](https://entra.microsoft.com), under **App registrations → New registration**:

- **Supported account types**: the same choice as the option `tenant` — any organization and personal accounts for
  `common`;
- **Redirect URI**, of the platform **Web**: the bundle's callback,
  `https://example.com/login/with/microsoft/callback`, to the character;
- under **Certificates & secrets**, a **client secret**: it ends on the date chosen there, so note when to renew it.

The scopes are `openid`, `profile` and `email`. `profile` is needed for the claim `oid`, not for the name.

## The package

```sh
composer require phil/identity-provider-microsoft-bundle
php bin/console secrets:set MICROSOFT_CLIENT_SECRET
```

With Symfony Flex, the recipe registers the bundle, writes `config/packages/phil_identity_provider_microsoft.yaml` and
adds `MICROSOFT_CLIENT_ID` to `.env`. Without it:

```php
// config/bundles.php
return [
    // ...
    Phil\IdentityProviderBundle\PhilIdentityProviderBundle::class => ['all' => true],
    Phil\IdentityProviderMicrosoftBundle\PhilIdentityProviderMicrosoftBundle::class => ['all' => true],
];
```

```yaml
# config/packages/phil_identity_provider_microsoft.yaml
phil_identity_provider_microsoft:
    client_id: '%env(MICROSOFT_CLIENT_ID)%'
    client_secret: '%env(MICROSOFT_CLIENT_SECRET)%'
```

The package adds no route: the sign-in uses the bundle's `/login/with/microsoft` and `/login/with/microsoft/callback`.

## With phil/browser-security-bundle

An application whose redirects out are listed adds the host the person is sent to:

```yaml
# config/packages/phil_browser_security.yaml
phil_browser_security:
    external_redirects:
        allow: ['login.microsoftonline.com']
```

## Worker mode

The services keep nothing from one request to the next: `kernel.reset` empties what a request read.
