<!-- phil-dev source-sha256=35979bba8cca6d10243564ec30730d08cc713aa8cc623b8104f6c478fad385ce -->
# Installation

## Prérequis

- PHP 8.5 ou une version plus récente, avec `ext-mbstring`, `ext-openssl` et `ext-sodium` ;
- Symfony 8.2.2 ;
- phil/identity-provider-bundle, avec son module `external` activé et Symfony Security configuré comme le dit son
  guide d'installation.

## L'application chez Microsoft

Dans le [centre d'administration Microsoft Entra](https://entra.microsoft.com), sous **App registrations → New
registration** :

- **Supported account types** : le même choix que l'option `tenant` — toute organisation et les comptes personnels
  pour `common` ;
- **Redirect URI**, de la plateforme **Web** : la fonction de rappel du bundle,
  `https://example.com/login/with/microsoft/callback`, au caractère près ;
- sous **Certificates & secrets**, un **client secret** : il prend fin à la date choisie là, notez donc quand le
  renouveler.

Les portées sont `openid`, `profile` et `email`. `profile` est nécessaire à la revendication `oid`, pas au nom.

## Le paquet

```sh
composer require phil/identity-provider-microsoft-bundle
php bin/console secrets:set MICROSOFT_CLIENT_SECRET
```

Avec Symfony Flex, la recette enregistre le bundle, écrit `config/packages/phil_identity_provider_microsoft.yaml` et
ajoute `MICROSOFT_CLIENT_ID` à `.env`. Sans elle :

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

Le paquet n'ajoute aucune route : la connexion utilise `/login/with/microsoft` et `/login/with/microsoft/callback` du
bundle.

## Avec phil/browser-security-bundle

Une application dont les redirections sortantes sont énumérées ajoute l'hôte où la personne est envoyée :

```yaml
# config/packages/phil_browser_security.yaml
phil_browser_security:
    external_redirects:
        allow: ['login.microsoftonline.com']
```

## Mode worker

Les services ne gardent rien d'une requête à l'autre : `kernel.reset` vide ce qu'une requête a lu.
