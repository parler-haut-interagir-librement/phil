<!-- phil-dev source-sha256=afed4ff423f23cab64704f2f862a0e8ed62f7dcb1af081cad294fef21e330f5e -->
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

Avec phil/identity-provider-bundle installé, le bundle fait de son port `Delegations` un alias de `AccountDelegations`.
Gardez `chain_limit` égal à son `oidc.actor_chain_limit`, 1 par défaut dans les deux.

Un jeton nomme qui agit, pas ce que cette personne peut faire : le site qui le reçoit ouvre une session ordinaire du
compte représenté. Une délégation n'en ouvre donc une que si elle nomme le droit `identity.sign-in` et aucun contexte.
Ce droit est retenu : accordez-le avec `allowWithheldRights: true`, à qui peut faire ailleurs tout ce que peut le compte.
Sans lui, le client reçoit `access_denied` ; la personne revient à son compte pour se connecter en son nom.

## La purge

Lancez `phil:delegated-accounts:purge-sessions` une fois par jour, par cron ou le Scheduler : elle oublie les chaînes
des sessions plus vieilles que `session_lifetime`.
