<!-- phil-dev source-sha256=4f1dbc38f8d35f944c0c519fbc838e325e839b5f57fe1bbd9b8619edae516176 -->
# Installation

## Prérequis

- PHP 8.5 ou une version plus récente, avec `ext-mbstring` et `ext-sodium` ;
- Symfony 8.2.2 ;
- phil/identity-provider-bundle, avec son module `external` activé et Symfony Security configuré comme le dit son
  guide d'installation.

## L'application chez Discord

Dans le [portail des développeurs de Discord](https://discord.com/developers/applications), créez une application,
puis sous **OAuth2** :

- **Redirects** : la fonction de rappel du bundle, `https://example.com/login/with/discord/callback`, au caractère
  près ;
- le **Client Secret**, qui n'est montré qu'une fois.

Les portées sont `identify` et `email`.

## Le paquet

```sh
composer require phil/identity-provider-discord-bundle
php bin/console secrets:set DISCORD_CLIENT_SECRET
```

Avec Symfony Flex, la recette enregistre le bundle, écrit `config/packages/phil_identity_provider_discord.yaml` et
ajoute `DISCORD_CLIENT_ID` à `.env`. Sans elle :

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

Le paquet n'ajoute aucune route : la connexion utilise `/login/with/discord` et `/login/with/discord/callback` du
bundle.

## Avec phil/browser-security-bundle

Une application dont les redirections sortantes sont énumérées ajoute l'hôte où la personne est envoyée :

```yaml
# config/packages/phil_browser_security.yaml
phil_browser_security:
    external_redirects:
        allow: ['discord.com']
```

## Mode worker

Les services ne gardent rien d'une requête à l'autre : `kernel.reset` vide ce qu'une requête a lu.
