<!-- phil-dev source-sha256=f3c4e50a4a497a4e587580e7352cb4a4b3597bf3305fecb5e7e5cf22e9af646a -->
# Installation

## Prérequis

- PHP 8.5 ou plus récent.
- Symfony 8.2, Doctrine DBAL 4.6 et DoctrineBundle pour les stockages en base de données.
- `doctrine/orm`, pour ajouter les tables au schéma qu'il génère ; sans lui, créez-les à partir de
  `DbalDelegationStore::configureSchema()` et `DbalActingStore::configureSchema()` dans une migration.
- `symfony/console`, pour `phil:delegated-accounts:purge-sessions`.
- `phil/identity-provider-bundle`, facultatif, pour la revendication `act` de ses jetons.

## Installer

```sh
composer require phil/delegated-accounts-bundle
```

La recette Flex enregistre `PhilDelegatedAccountsBundle` et copie `config/packages/phil_delegated_accounts.yaml`, qui
garde les deux stockages sur la connexion DBAL par défaut. Sans Flex, ajoutez le bundle à `config/bundles.php` :

```php
return [
    // ...
    Phil\DelegatedAccountsBundle\PhilDelegatedAccountsBundle::class => ['all' => true],
];
```

## Les tables

```sh
bin/console doctrine:migrations:diff
bin/console doctrine:migrations:migrate
```

La migration crée `phil_delegation`, une ligne par délégation, et `phil_delegation_session`, une ligne par session qui
agit pour un autre compte. Renommez-les sous `dbal`.

## Tuteurs

La délégation d'un tuteur ne tient que tant que l'application dit que le titulaire est mineur. Nommez dans `minors` un
service qui implémente `Phil\DelegatedAccounts\Contract\Minors` ; sans lui, aucune délégation de tuteur ne tient. Voir
[Points d'extension](extension-points.md).

## Le fournisseur d'identité

Avec phil/identity-provider-bundle installé, rien de plus n'est nécessaire : le bundle fait de son port `Delegations`
un alias de `AccountDelegations`. Gardez `chain_limit` égal à son `oidc.actor_chain_limit`, 1 par défaut dans les deux.

## La purge

Lancez `phil:delegated-accounts:purge-sessions` une fois par jour, par cron ou le Scheduler : elle oublie les chaînes
des sessions plus vieilles que `session_lifetime`.
