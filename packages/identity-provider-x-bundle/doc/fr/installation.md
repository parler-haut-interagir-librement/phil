<!-- phil-dev source-sha256=870c3f8b62c992ba5a1ae18110cf030e15770db164ba635542fb732c6e9bb25f -->
# Installation

## Prérequis

- PHP 8.5 ou une version plus récente, avec `ext-mbstring` et `ext-sodium` ;
- Symfony 8.2.2 ;
- phil/identity-provider-bundle, avec son module `external` activé et Symfony Security configuré comme le dit son
  guide d'installation.

## L'application chez X

Dans la [console des développeurs de X](https://console.x.com), créez une application, puis sous **User authentication
settings** :

- **Type of App** : **Web App**, un client confidentiel ;
- **Callback URI** : la fonction de rappel du bundle, `https://example.com/login/with/x/callback`, au caractère près ;
- **Request email from users** : activé, avec les adresses de la politique de confidentialité et des conditions
  d'utilisation que X demande alors.

Les portées sont `users.read`, `tweet.read` et `users.email`. X exige `tweet.read` pour lire qui s'est connecté ; le
paquet ne lit aucune publication.

Les codes de X prennent fin 30 secondes après avoir été donnés : la fonction de rappel échange le code aussitôt, et
une page qui attend avant elle perd la connexion.

## Le paquet

```sh
composer require phil/identity-provider-x-bundle
php bin/console secrets:set X_CLIENT_SECRET
```

Avec Symfony Flex, la recette enregistre le bundle, écrit `config/packages/phil_identity_provider_x.yaml` et ajoute
`X_CLIENT_ID` à `.env`. Sans elle :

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

Le paquet n'ajoute aucune route : la connexion utilise `/login/with/x` et `/login/with/x/callback` du bundle.

## Avec phil/browser-security-bundle

Une application dont les redirections sortantes sont énumérées ajoute l'hôte où la personne est envoyée :

```yaml
# config/packages/phil_browser_security.yaml
phil_browser_security:
    external_redirects:
        allow: ['x.com']
```

## Mode worker

Les services ne gardent rien d'une requête à l'autre : `kernel.reset` vide ce qu'une requête a lu.
