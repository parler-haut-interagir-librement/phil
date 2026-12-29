<!-- phil-dev source-sha256=5c01ef830cfccf4ffa97e9d1fb3f10f281d62eba60b60d2dc24684b98f7124d5 -->
# Mise à niveau

[English](UPGRADE.md)

Ce qui change d'une version de `phil/commerce-returns-bundle` à la suivante, et ce qu'une application doit faire. Le
[journal des modifications](CHANGELOG.fr.md) liste tous les changements.

## De la 0.5.0 à la 0.6.0

Sur MySQL et MariaDB, ces colonnes prennent la collation `utf8mb4_bin`, comme les numéros de commande et les clients
de `phil/commerce-bundle` 0.8 :

| Table | Colonnes |
|---|---|
| `phil_commerce_return` | `order_number` |
| `phil_commerce_return_credit_note` | `order_number` |
| `phil_commerce_return_order_lock` | `order_number` |

`doctrine:migrations:diff` écrit une seule migration pour ce module et `phil/commerce-bundle` ; exécutez-la avec
`doctrine:migrations:migrate`. Chaque ligne est gardée. Le serveur réécrit les tables et retient les écritures pendant
ce temps : choisissez un moment calme pour les grandes. Sur PostgreSQL et SQLite, le diff est vide.

L'ancienne collation prenait `a-1` pour `A-1` : une ligne écrite sous une autre casse que sa commande était trouvée
avec elle, et ne l'est plus après la migration. Listez ces lignes **avant** la migration, et écrivez-y le numéro exact
de la commande. Rien de listé, rien à faire :

```sql
SELECT 'phil_commerce_return.order_number' AS source, o.number, x.order_number FROM phil_commerce_order o
    JOIN phil_commerce_return x ON x.order_number = o.number AND CAST(x.order_number AS BINARY) <> CAST(o.number AS BINARY)
UNION ALL SELECT 'phil_commerce_return_credit_note.order_number' AS source, o.number, x.order_number FROM phil_commerce_order o
    JOIN phil_commerce_return_credit_note x ON x.order_number = o.number AND CAST(x.order_number AS BINARY) <> CAST(o.number AS BINARY)
UNION ALL SELECT 'phil_commerce_return_order_lock.order_number' AS source, o.number, x.order_number FROM phil_commerce_order o
    JOIN phil_commerce_return_order_lock x ON x.order_number = o.number AND CAST(x.order_number AS BINARY) <> CAST(o.number AS BINARY);
```

Jusqu'à la 0.5, un retour ne pouvait pas être écrit du tout sur MySQL et MariaDB : la colonne `lines`, un mot réservé
là-bas, n'était pas entre guillemets. Les tables sont les mêmes, et cette correction ne demande aucune migration.

### Un bordereau sans commande

`ReturnSlip::$orderNumber` vaut `null` pour un retour sans reçu, au lieu de `no-receipt:` suivi de l'identifiant du
client. Un `ReturnSlipRenderer` à vous omet alors la commande ; `PagedMediaReturnSlips` le fait.

### Commandes qu'un échange a payées en entier

Jusqu'à la 0.5, une commande payée en entier par un échange n'était pas annoncée par `OrderPurchased`. Elle l'est
désormais ; les commandes déjà payées ainsi ne sont pas annoncées après coup. Cette requête liste les commandes qu'un
échange a payées, en partie ou en entier :

```sql
SELECT DISTINCT order_number FROM phil_commerce_payment WHERE method = 'exchange';
```

À celles qui sont payées en entier et dont le dernier paiement fut l'échange, accordez à la main les cours,
téléchargements et places qu'elles ont achetés.

## De la 0.4.0 à la 0.5.0

### Deux colonnes pour les taxes de la livraison

Un retour qui rend la livraison rend maintenant aussi ses taxes, gardées à part sur le retour et sur sa note de crédit.
Générez la migration avec `doctrine:migrations:diff` et passez-la avant que le nouveau code serve une requête. Elle
contient ces instructions, les mêmes sur MySQL, MariaDB, PostgreSQL et SQLite :

```sql
ALTER TABLE phil_commerce_return ADD delivery_taxes BIGINT DEFAULT 0 NOT NULL;
ALTER TABLE phil_commerce_return_credit_note ADD delivery_taxes BIGINT DEFAULT 0 NOT NULL;
```

Les retours et les notes de crédit déjà stockés lisent zéro et gardent leur valeur : les taxes qu'un retour précédent n'a
pas rendues ne sont pas rattrapées. Pour les trouver, listez les retours dont `delivery_refund` est supérieur à zéro, et
comparez chacun aux taxes de la livraison sur le reçu de la commande.

Une application qui taxe elle-même la livraison, sans `phil/commerce-logistics-bundle`, donne l'origine `shipping` à ses
ajustements de taxe, sinon ils restent hors du retour. Voir [La livraison](doc/fr/returns.md#la-livraison).
