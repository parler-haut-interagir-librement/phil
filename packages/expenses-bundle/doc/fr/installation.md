<!-- phil-dev source-sha256=aab15d76817743e85f73a004d78a293ab37a36eccb809d6f5efba24ba1f16c12 -->
# Installation

```sh
composer require phil/expenses-bundle
```

Enregistrez ensuite le bundle dans `config/bundles.php`, après DoctrineBundle :

```php
Phil\ExpensesBundle\PhilExpensesBundle::class => ['all' => true],
```

Le paquet demande PHP 8.5 ou une version plus récente, Symfony 8.2 ou une version plus récente et l'ORM Doctrine 3.8 ou
une version plus récente. Sans DoctrineBundle, le bundle n'enregistre que la politique : une application qui stocke
ses notes de frais autrement déclare elle-même les autres services, avec son propre `ExpenseRepository`.

## Les tables

Avec DoctrineBundle, le bundle mappe ses modèles du Domain — `phil_expense_claim`, `phil_expense_line`,
`phil_expense_receipt` et `phil_expense_journal` — et Doctrine Migrations les génère avec celles de l'application :

```sh
bin/console doctrine:migrations:diff
```

### Collation des clés

**Les clés se comparent octet par octet**, comme PHP les compare : les demandes d'`Ann` ne sont jamais celles d'`ann`.
`BinaryKeysListener` donne à ces champs la collation binaire quand l'ORM charge leurs métadonnées sur MySQL ou MariaDB ;
le mappage lui-même reste le même sur toutes les plateformes.

| Table | Colonnes en `utf8mb4_bin` sur MySQL et MariaDB |
|---|---|
| `phil_expense_claim` | `first_approver`, `paid_by`, `requester`, `second_approver` |
| `phil_expense_journal` | `actor` |

Sur MySQL et MariaDB, ces colonnes prennent le jeu de caractères `utf8mb4` et la collation `utf8mb4_bin` : la collation
par défaut de MySQL 8, `utf8mb4_0900_ai_ci`, ignore la casse et les accents. PostgreSQL et SQLite comparent déjà les
octets : leurs colonnes gardent la valeur par défaut.

### Mise à niveau depuis 0.1

Exécutez la migration que `doctrine:migrations:diff` écrit **avant** que le nouveau code réponde : l'ORM lit les
nouvelles colonnes à chaque page. Chaque ligne est gardée.

**Sur toutes les plateformes**, elle ajoute la version des notes et le compte des changements de leurs reçus :

```sql
ALTER TABLE phil_expense_claim ADD receipt_changes INT DEFAULT 0 NOT NULL;
ALTER TABLE phil_expense_claim ADD version INT DEFAULT 1 NOT NULL;
```

À partir de là, un `flush` peut lever `OptimisticLockException` : voir [Deux requêtes à la
fois](expenses.md#deux-requêtes-à-la-fois). Avant, une ligne pouvait se joindre à une note pendant sa soumission. Pour
trouver ces notes, cherchez parmi celles au statut `submitted` ou `approved` avec `required_approvals` à 1 un `total`
au-dessus de votre `second_approval_above`, et renvoyez à leur demandeur celles qui ne sont pas encore approuvées.

**Sur MySQL et MariaDB**, les colonnes du tableau ci-dessus gardaient la collation par défaut de la connexion avant
la 0.2. La migration les amène à `utf8mb4_bin` ; elle a été essayée sur MySQL 8.4 et MariaDB 11.8. Le serveur réécrit les
tables et retient les écritures pendant ce temps : choisissez un moment calme pour les grandes.

**Ce que la collation avait déjà confondu reste à réparer.** Un export des données d'`ann` fait avant la migration
contenait aussi les demandes d'`Ann`, avec leurs lignes et leurs reçus : s'il a été remis, traitez-le comme une
divulgation. Les tables elles-mêmes n'ont rien mêlé : chaque demande a gardé la personne qui l'a faite. Une application
qui écrivait une même personne de deux façons, comme `Ann` et `ann`, en a maintenant deux : ramenez les lignes à une
seule écriture avant la migration.

`utf8mb4_bin` ignore les espaces à la fin d'un texte. Le bundle compare les personnes qui font une demande avec la
longueur de leur identifiant, pour qu'`ann` suivi d'une espace n'exporte jamais ce qui est à `ann`.

## La commande quotidienne

Les notes de frais répétées sont rédigées une fois par jour, par cron ou par Symfony Scheduler :

```sh
bin/console phil:expenses:repeat
```

## Les reçus

Le bundle ne stocke aucun fichier. L'application garde chaque reçu dans son stockage privé, puis le joint à une note
par sa clé, son nom et son type ; elle ne sert le fichier qu'au demandeur, aux réviseurs et à la personne qui paie,
comme ses rôles le décident. Voir [Notes de frais](expenses.md).

## Paquets optionnels

| Paquet | Ce qu'il ajoute |
|---|---|
| symfony/console | La commande `phil:expenses:repeat`. |
| phil/privacy-bundle | Les notes de frais d'une personne dans sa demande d'accès. |
