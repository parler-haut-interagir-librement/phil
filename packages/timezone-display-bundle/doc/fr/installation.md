<!-- phil-dev source-sha256=aebb5e330cac348ff2d399480d6c30b980510be4df4fc31e7482e7f0b10e440e -->
# Installation

```sh
composer require phil/timezone-display-bundle
```

La recette Flex enregistre le bundle, écrit `config/packages/phil_timezone_display.yaml` et
`config/routes/phil_timezone_display.yaml`. Sans Flex, enregistrez le bundle dans `config/bundles.php` :

```php
Phil\TimezoneDisplayBundle\PhilTimezoneDisplayBundle::class => ['all' => true],
```

Le paquet demande PHP 8.5 ou plus récent avec l'extension `intl`, Symfony 8.2.2 ou plus récent, Twig 3.32.1 ou plus
récent et Doctrine DBAL 4.6 ou plus récent. Ses gabarits sont traduits : activez `framework.translator`.

## La table

Les fuseaux des comptes vivent dans la table `phil_timezone_display_accounts` de la connexion Doctrine configurée. Avec
doctrine/orm installé, le bundle l'ajoute au schéma que génère l'ORM, pour que la prochaine migration la crée :

```sh
bin/console doctrine:migrations:diff
bin/console doctrine:migrations:migrate
```

Sans l'ORM, créez-la à partir de `TimezoneDisplayTables::configure()`. Une application qui garde le fuseau sur sa
propre entité d'utilisateur nomme plutôt son propre magasin, comme le montrent les
[points d'extension](extension-points.md), et n'a besoin d'aucune table.

## La route

```yaml
# config/routes/phil_timezone_display.yaml
phil_timezone_display:
    resource: '@PhilTimezoneDisplayBundle/config/routes.php'
    prefix: /time-zone
```

Le formulaire de la proposition y envoie sa réponse, et demande `framework.csrf_protection` ; sans elle, le conteneur
refuse de se construire, à moins que `phil_timezone_display.offer` vaille `false`.

## Le compte

Le compte est l'utilisateur Symfony connecté, nommé par son identifiant d'utilisateur : installez
symfony/security-bundle avec un pare-feu sur les pages qui montrent des heures. Sans Security, ou pour un visiteur non
connecté, le serveur écrit dans le fuseau de l'événement ou du site, le navigateur le réécrit dans le sien, et aucune
proposition n'apparaît.

## Les contrôleurs Stimulus

Les contrôleurs `local-time` et `browser-time-zone` viennent avec phil/timezone-display, dans son dossier `assets/`.
Avec le StimulusBundle de Symfony UX et AssetMapper ou Webpack Encore, ajoutez le paquet à `assets/controllers.json` :

```json
{
    "controllers": {
        "@phil/timezone-display": {
            "local-time": { "enabled": true, "fetch": "eager" },
            "browser-time-zone": { "enabled": true, "fetch": "eager" }
        }
    }
}
```

Sans JavaScript, l'heure du serveur reste et la proposition reste cachée.
