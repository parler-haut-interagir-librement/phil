<!-- phil-dev source-sha256=2d3f29461e04da4d94bd7777891349f053a1980e84632d64457c1bc73ea8a0ff -->
# Installation

## Prérequis

- PHP 8.5 ou une version plus récente, avec `ext-mbstring` et `ext-sodium` ;
- Symfony 8.2.2 ;
- phil/identity-provider-bundle, avec son module `external` activé et Symfony Security configuré comme le dit son
  guide d'installation.

## L'application chez Facebook

Dans [Meta for Developers](https://developers.facebook.com/apps), créez une application avec **Facebook Login** :

- **Valid OAuth Redirect URIs** : la fonction de rappel du bundle, `https://example.com/login/with/facebook/callback`,
  au caractère près, avec le mode strict que Facebook exige ;
- la permission `email`, à côté de `public_profile` ;
- l'application publiée, sans quoi seules les personnes de sa propre équipe se connectent.

L'identifiant client est l'**App ID**, le secret client l'**App secret**. Activez **Require App Secret** : le paquet
prouve chaque appel avec lui.

Facebook documente son point de terminaison des jetons comme un `GET` dont l'adresse contient le secret de
l'application, et celui du profil comme un `GET` qui contient le jeton d'accès. Les messages du paquet ne contiennent
jamais d'adresse, et il crée son propre client HTTP, sans journal : celui d'une application écrirait les deux dans son
journal et son profileur.

## Le paquet

```sh
composer require phil/identity-provider-facebook-bundle
php bin/console secrets:set FACEBOOK_CLIENT_SECRET
```

Avec Symfony Flex, la recette enregistre le bundle, écrit `config/packages/phil_identity_provider_facebook.yaml` et
ajoute `FACEBOOK_CLIENT_ID` à `.env`. Sans elle :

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

Le paquet n'ajoute aucune route : la connexion utilise `/login/with/facebook` et `/login/with/facebook/callback` du
bundle.

## Avec phil/browser-security-bundle

Une application dont les redirections sortantes sont énumérées ajoute l'hôte où la personne est envoyée :

```yaml
# config/packages/phil_browser_security.yaml
phil_browser_security:
    external_redirects:
        allow: ['www.facebook.com']
```

## Mode worker

Les services ne gardent rien d'une requête à l'autre : `kernel.reset` vide ce qu'une requête a lu.
