# Installation

## Requirements

- PHP 8.5 or later, with `ext-mbstring` and `ext-sodium`;
- Symfony 8.2.2;
- phil/identity-provider-bundle, with its module `external` on and Symfony Security configured as its installation
  guide says.

## The application at Discord

In the [Discord developer portal](https://discord.com/developers/applications), create an application, then under
**OAuth2**:

- **Redirects**: the bundle's callback, `https://example.com/login/with/discord/callback`, to the character;
- the **Client Secret**, which is shown once.

The scopes are `identify` and `email`.

## The package

```sh
composer require phil/identity-provider-discord-bundle
php bin/console secrets:set DISCORD_CLIENT_SECRET
```

With Symfony Flex, the recipe registers the bundle, writes `config/packages/phil_identity_provider_discord.yaml` and
adds `DISCORD_CLIENT_ID` to `.env`. Without it:

```php
// config/bundles.php
return [
    // ...
    Phil\IdentityProviderBundle\PhilIdentityProviderBundle::class => ['all' => true],
    Phil\IdentityProviderDiscordBundle\PhilIdentityProviderDiscordBundle::class => ['all' => true],
];
```

```yaml
# config/packages/phil_identity_provider_discord.yaml
phil_identity_provider_discord:
    client_id: '%env(DISCORD_CLIENT_ID)%'
    client_secret: '%env(DISCORD_CLIENT_SECRET)%'
```

The package adds no route: the sign-in uses the bundle's `/login/with/discord` and `/login/with/discord/callback`.

## With phil/browser-security-bundle

An application whose redirects out are listed adds the host the person is sent to:

```yaml
# config/packages/phil_browser_security.yaml
phil_browser_security:
    external_redirects:
        allow: ['discord.com']
```

## Worker mode

The services keep nothing from one request to the next: `kernel.reset` empties what a request read.
