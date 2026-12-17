<!-- phil-dev source-sha256=393a0b8ecb8eccaba4bcb16c9940d0f2d08dffd8175726bd1c09a7c94aa79106 -->
# Installation

## Prérequis

- PHP 8.5 ou plus récent, avec `ext-mbstring`, `ext-openssl` et `ext-sodium` ;
- Symfony 8.2.2 ;
- phil/identity-provider-bundle, avec son module `external` activé et Symfony Security configuré comme le dit son
  guide d'installation ;
- un pool de cache partagé par les serveurs, qui garde les clés d'Apple, les connexions qui attendent la réponse
  d'Apple et les notifications reçues, et un magasin de verrous partagé par eux quand les notifications sont reçues ;
- `web-token/jwt-library`, exigé par ce paquet : il vérifie les signatures des jetons d'Apple.

## Les identifiants chez Apple

Dans le compte Apple Developer, sous **Certificates, Identifiers & Profiles** :

1. un **App ID** avec la capacité **Sign in with Apple** ;
2. un **Services ID**, l'identifiant client de la connexion web, comme `com.example.web`, avec **Sign in with Apple**
   configuré : l'App ID principal, le domaine de l'application, et la **Return URL**, le rappel du bundle
   `https://example.com/login/with/apple/callback` tel que le routeur le génère — l'adresse doit correspondre au
   caractère près, et Apple n'accepte que `https://` ;
3. une **clé** avec **Sign in with Apple** activé pour l'App ID : Apple donne son identifiant de clé, dix caractères,
   et laisse télécharger le fichier `.p8` une seule fois.

L'identifiant d'équipe, dix caractères lui aussi, s'affiche en haut du compte. Sur l'App ID principal — Apple ne
l'inscrit que là, un par groupe d'applications et clé —, le **Server-to-Server Notification Endpoint** est l'adresse du
récepteur des [notifications](notifications.md), quand il est activé ; cet App ID va dans `notifications.audiences`.

Gardez les identifiants dans l'environnement et la clé dans les secrets de Symfony :

```sh
php bin/console secrets:set APPLE_TEAM_KEY AuthKey_FGHIJ67890.p8
```

La clé ne va jamais dans un fichier de configuration : un `team_key` dont la valeur contient `PRIVATE KEY` est refusé
à la compilation du conteneur. Une clé qui doit rester dans un KMS ou un HSM est donnée comme service à la place ;
voir les [points d'extension](extension-points.md).

## Le paquet

```sh
composer require phil/identity-provider-apple-bundle
```

Avec Symfony Flex, la recette enregistre le bundle, écrit `config/packages/phil_identity_provider_apple.yaml` et
`config/routes/phil_identity_provider_apple.yaml`, et ajoute `APPLE_SERVICES_ID`, `APPLE_TEAM_ID` et `APPLE_KEY_ID` à
`.env`. Sans elle, enregistrez le bundle et écrivez la configuration :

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

Le module `external` du bundle doit être activé :

```yaml
# config/packages/phil_identity_provider.yaml
phil_identity_provider:
    modules:
        external: true
```

## Les routes

La connexion passe par les routes du bundle : `/login/with/apple` et `/login/with/apple/callback`, qui accepte le
`POST` par lequel Apple répond. Le paquet ajoute une route à lui, le point d'entrée des
[notifications](notifications.md), qui ne répond que si `notifications.enabled` est activé :

```yaml
# config/routes/phil_identity_provider_apple.yaml
phil_identity_provider_apple:
    resource: '@PhilIdentityProviderAppleBundle/config/routes.php'
    prefix: /identity/apple
```

## Le pare-feu

L'`ExternalAuthenticator` du bundle répond au rappel ; il est déjà parmi les authentificateurs personnalisés du
pare-feu quand le bundle est installé. Le point d'entrée des notifications est appelé par Apple, sans session :
laissez-le en accès anonyme.

```yaml
# config/packages/security.yaml
security:
    access_control:
        - { path: ^/identity/apple/notifications$, roles: PUBLIC_ACCESS }
```

La réponse d'Apple est un `POST` depuis son propre site : le cookie de session, `SameSite=Lax` par défaut, ne vient
pas avec elle. La connexion n'en a pas besoin — sa tentative est gardée dans le pool de cache et liée au navigateur par
le cookie du paquet, `SameSite=None` —, mais une personne déjà connectée qui lie Apple arrive au rappel sans sa
session ; voir [Liaison des comptes](linking.md#liaison-et-dissociation).

## Mode worker

Les services ne gardent rien d'une requête à l'autre : le document de découverte lu dans une requête est oublié par
`kernel.reset`, et le client HTTP oublie les adresses qu'il a résolues. Le document, les clés et les tentatives restent
dans le pool de cache ; la clé de l'équipe est relue à chaque signature.
