<!-- phil-dev source-sha256=ff00498b98acb22a3d35935fcbbe52ac4217c2e9e95024a7a235b94adc74a6a7 -->
# Installation

```sh
composer require phil/locale-bundle
```

La recette Flex enregistre le bundle, écrit `config/packages/phil_locale.yaml` et `config/routes/phil_locale.yaml`. Sans
Flex, enregistrez le bundle dans `config/bundles.php` :

```php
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
