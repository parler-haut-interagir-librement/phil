<!-- phil-dev source-sha256=5f63e4517dbeb4f0b851ccf61c05733b1fc0169f5b6815f50b28ea38f2b72cd3 -->
# Installation

```sh
composer require phil/locale-bundle
```

La recette Flex enregistre le bundle, écrit `config/packages/phil_locale.yaml` et `config/routes/phil_locale.yaml`. Sans
Flex, enregistrez le bundle dans `config/bundles.php`, après celui du kit avec lequel il dessine :

```php
Phil\UxKitBundle\PhilUxKitBundle::class => ['all' => true],
Phil\LocaleBundle\PhilLocaleBundle::class => ['all' => true],
```

Le paquet demande PHP 8.5 ou plus récent avec `ext-intl` et `ext-mbstring`, et Symfony 8.2.2 ou plus récent. Son
sélecteur est traduit : activez `framework.translator`.

## Les langues

Nommez les langues dans lesquelles le site est traduit, celle par défaut en premier ; la
[configuration](configuration.md) montre le reste :

```yaml
# config/packages/phil_locale.yaml
phil_locale:
    locales: [fr, en]
```

Quand `framework.enabled_locales` est rempli, il doit les contenir toutes : sinon le conteneur refuse de se construire,
puisque Symfony laisserait tomber les traductions de celle qui manque.

## La route

```yaml
# config/routes/phil_locale.yaml
phil_locale:
    resource: '@PhilLocaleBundle/config/routes.php'
    prefix: /locale
```

Le sélecteur y envoie un choix. Gardez-la hors d'un préfixe qui contient `_locale`, et ouverte aux visiteurs non
connectés. Un site dont chaque page a une adresse par langue, et qui emploie `phil_locale_switcher()` sans `remember`,
n'en a pas besoin.

## Les recettes du kit

Le sélecteur et l'offre d'une langue sont dessinés avec trois recettes de `phil/ux-kit-bundle`, `alert`, `button` et
`link` : installez-les comme le dit le
[guide du kit](https://github.com/parler-haut-interagir-librement/ux-kit-bundle/blob/main/doc/fr/installation.md). Une
application qui écrit son propre balisage à partir de `phil_locale_links()` n'en a pas besoin.

## La table

Avec Doctrine ORM, les langues choisies par les comptes vivent dans la table `phil_locale_account`, que crée la prochaine
migration :

```sh
bin/console doctrine:migrations:diff
bin/console doctrine:migrations:migrate
```

Le compte est l'utilisateur Symfony connecté, nommé par son identifiant d'utilisateur ; il demande
symfony/security-bundle. Une application qui garde la langue sur sa propre entité d'utilisateur met
`account_table: false` et implémente un port, comme le montrent les [points d'extension](extension-points.md). Sans l'un
ni l'autre, un choix n'est gardé que dans le navigateur.

Avec plusieurs gestionnaires d'entités, la table va à celui par défaut ; `entity_manager` en nomme un autre.
