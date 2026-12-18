<!-- phil-dev source-sha256=454cfc99ab6012a856d2b6bb1217119840deb951fcaeac57330d11dab0ef9992 -->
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
