<!-- phil-dev source-sha256=c44fe4c1fe4c8547cbabd732570847dd605536ae38dafff3c06bcd7c273450c5 -->
# Installation

## Prérequis

| Prérequis | Version | Pourquoi |
|---|---|---|
| PHP | 8.5 ou plus récent | Le plancher que le module déclare et sur lequel il est testé |
| `ext-mbstring` | toute | Compte les caractères des détenteurs et des notes |
| `phil/commerce-bundle` | ^0.2@dev ou ^0.3@dev | Le noyau sur lequel le module se branche : ses commandes, ses paiements, `SellableResolver` et `PaymentGateway` |
| `phil/ddd-bundle` | ^0.1@dev | `InvalidValue` et `DomainError` |
| `phil/money` | ^0.1@dev | Les soldes et les mouvements |
| `phil/paged-media` | ^0.1@dev | La carte-cadeau imprimée |
| `doctrine/orm` | ^3.7 | Les attributs de correspondance des instruments et des mouvements, et l'adaptateur du dépôt |
| `doctrine/dbal` | ^4.5 | La violation de contrainte d'unicité que l'adaptateur intercepte quand une autre requête a émis d'abord les cartes d'une commande |
| `doctrine/event-manager` | ^2.1 | Les écouteurs Doctrine de l'application, donnés au gestionnaire d'entités qui stocke les cartes d'une commande |
| `psr/clock` | ^1.0 | Le moment où un remboursement rend la valeur |
| `symfony/uid` | ^8.2 | Les identifiants des instruments et des mouvements |
| `symfony/dependency-injection`, `symfony/config` | ^8.2 | La classe du bundle et son arbre de configuration |

## Installer

```sh
composer require phil/commerce-bundle phil/commerce-stored-value-bundle
```

## Enregistrer

Avec Symfony Flex, la recette de chaque paquet enregistre son bundle ; les valeurs par défaut du module n'exigent aucun fichier de configuration.
Sans Flex :

Enregistrez le noyau et le module ; l'ordre des deux lignes n'a pas d'importance.

```php
// config/bundles.php
return [
    // ...
    Phil\CommerceBundle\PhilCommerceBundle::class => ['all' => true],
    Phil\CommerceStoredValueBundle\PhilCommerceStoredValueBundle::class => ['all' => true],
];
```

Enregistré sans le noyau, le module fait échouer la construction du conteneur :

```text
PhilCommerceStoredValueBundle is a module of the core of commerce: register PhilCommerceBundle, from phil/commerce-bundle, too.
```

## Configurer

Chaque clé est facultative.

```yaml
# config/packages/phil_commerce_stored_value.yaml
phil_commerce_stored_value:
    gift_card:
        label: 'Gift card'        # how a gift card line reads, before its value
        tax_category: exempt      # selling a gift card is, in most places, not taxed
        max_value: 100000         # the highest value sold, in minor units
    code_mail:
        enabled: false            # true to send the codes by email, with symfony/mailer
        from: ~                   # the address they are sent from, required when enabled
        from_name: ~              # the name beside it
        shop: ~                   # the name of the shop, required when enabled
        secret: '%kernel.secret%' # what the codes are sealed with until the transport sends them
```

Envoyer les codes par courriel demande `symfony/mailer` : voir
[Envoyer le code par courriel](stored-value.md#envoyer-le-code-par-courriel).

Donnez au noyau un taux de taxe pour cette catégorie, à zéro là où la vente d'une carte-cadeau n'est pas taxée.

## Stockage

Les services lisent un dépôt : avec DoctrineBundle, le module les enregistre avec son adaptateur Doctrine — générez une
migration pour ses deux tables — ; sans lui, seul le vendable de carte-cadeau est enregistré, et l'application déclare
le reste avec son propre adaptateur.

```sh
bin/console doctrine:migrations:diff
bin/console doctrine:migrations:migrate
```

Le module ne fournit aucune migration : l'application la génère à partir de la correspondance, comme pour ses propres
entités.

### Passer d'une version 0.2.4 ou antérieure

Une table des lots, `phil_commerce_stored_value_batch`, garde l'étiquette de chaque lot, unique, son moment et son
nombre de cartes ([Lots](stored-value.md#lots)) ; la table des instruments gagne une colonne qui accepte `NULL`,
`batch`, l'identifiant du lot où une carte-cadeau a été émise, et son index. `doctrine:migrations:diff` écrit la
migration ; elle revient à ce qui suit.

MySQL et MariaDB :

```sql
CREATE TABLE phil_commerce_stored_value_batch (
    id CHAR(36) NOT NULL,
    label VARCHAR(64) NOT NULL,
    issued_at DATETIME NOT NULL,
    card_count INT NOT NULL,
    UNIQUE INDEX phil_commerce_stored_value_batch_label (label),
    PRIMARY KEY (id)
);
ALTER TABLE phil_commerce_stored_value_instrument ADD batch CHAR(36) DEFAULT NULL;
CREATE INDEX phil_commerce_stored_value_instrument_batch ON phil_commerce_stored_value_instrument (batch);
```

PostgreSQL (SQLite : `DATETIME` au lieu de `TIMESTAMP(0) WITHOUT TIME ZONE`) :

```sql
CREATE TABLE phil_commerce_stored_value_batch (
    id CHAR(36) NOT NULL,
    label VARCHAR(64) NOT NULL,
    issued_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
    card_count INT NOT NULL,
    PRIMARY KEY (id)
);
CREATE UNIQUE INDEX phil_commerce_stored_value_batch_label ON phil_commerce_stored_value_batch (label);
ALTER TABLE phil_commerce_stored_value_instrument ADD batch CHAR(36) DEFAULT NULL;
CREATE INDEX phil_commerce_stored_value_instrument_batch ON phil_commerce_stored_value_instrument (batch);
```

La table commence vide, et les cartes existantes laissent la colonne vide : elles n'appartiennent à aucun lot.

### Passer de la version 0.1

La table des mouvements gagne deux colonnes nullables et deux contraintes d'unicité, qui empêchent qu'une valeur soit
créée deux fois ([Valeur créée une seule fois](stored-value.md#valeur-créée-une-seule-fois)) : `issued_unit`, le rang
d'une carte parmi les cartes qu'a émises sa commande, et `idempotency_key`. `doctrine:migrations:diff` écrit la
migration ; elle revient à ce qui suit.

MySQL et MariaDB :

```sql
ALTER TABLE phil_commerce_stored_value_movement
    ADD issued_unit INT DEFAULT NULL,
    ADD idempotency_key VARCHAR(128) DEFAULT NULL;
CREATE UNIQUE INDEX phil_commerce_stored_value_movement_issued_unit
    ON phil_commerce_stored_value_movement (order_number, kind, issued_unit);
CREATE UNIQUE INDEX phil_commerce_stored_value_movement_idempotency_key
    ON phil_commerce_stored_value_movement (instrument, idempotency_key);
```

PostgreSQL :

```sql
ALTER TABLE phil_commerce_stored_value_movement ADD issued_unit INT DEFAULT NULL;
ALTER TABLE phil_commerce_stored_value_movement ADD idempotency_key VARCHAR(128) DEFAULT NULL;
CREATE UNIQUE INDEX phil_commerce_stored_value_movement_issued_unit
    ON phil_commerce_stored_value_movement (order_number, kind, issued_unit);
CREATE UNIQUE INDEX phil_commerce_stored_value_movement_idempotency_key
    ON phil_commerce_stored_value_movement (instrument, idempotency_key);
```

Les lignes existantes gardent les deux colonnes vides. Un index unique laisse un nombre quelconque de lignes laisser
vide une colonne qui en fait partie, sur MySQL, MariaDB, PostgreSQL et SQLite, si bien que les cartes émises avant la
mise à niveau, et les mouvements sans clé, n'entrent jamais en collision ; les cartes qu'une commande émet ensuite
prennent les rangs qui suivent ceux qu'elle avait déjà.

## Mise à niveau vers la 0.4

Sur MySQL et MariaDB, ces colonnes prennent la collation `utf8mb4_bin`, comme les numéros de commande et les clients
de `phil/commerce-bundle` 0.8 :

| Table | Colonnes |
|---|---|
| `phil_commerce_stored_value_instrument` | `holder` |
| `phil_commerce_stored_value_movement` | `idempotency_key`, `order_number` |

`doctrine:migrations:diff` écrit une seule migration pour ce module et `phil/commerce-bundle` ; exécutez-la avec
`doctrine:migrations:migrate`. Chaque ligne est gardée. Le serveur réécrit les tables et retient les écritures pendant
ce temps : choisissez un moment calme pour les grandes. Sur PostgreSQL et SQLite, le diff est vide.

L'ancienne collation prenait `a-1` pour `A-1` : une ligne écrite sous une autre casse que sa commande était trouvée
avec elle, et ne l'est plus après la migration. Listez ces lignes **avant** la migration, et écrivez-y le numéro exact
de la commande. Rien de listé, rien à faire :

```sql
SELECT 'phil_commerce_stored_value_movement.order_number' AS source, o.number, x.order_number FROM phil_commerce_order o
    JOIN phil_commerce_stored_value_movement x ON x.order_number = o.number AND CAST(x.order_number AS BINARY) <> CAST(o.number AS BINARY);
```

Elle prenait aussi `ann` pour `Ann`. Si l'application écrivait la même personne de deux façons, ce qui est à elle se
sépare après la migration : listez ces personnes **avant**, et écrivez l'identifiant que l'application emploie
aujourd'hui. Pour deux personnes différentes, rien à faire :

```sql
SELECT p.person, GROUP_CONCAT(DISTINCT CONVERT(p.person USING utf8mb4) COLLATE utf8mb4_bin) AS spellings FROM (
    SELECT holder AS person FROM phil_commerce_stored_value_instrument WHERE holder IS NOT NULL
) p GROUP BY p.person HAVING COUNT(DISTINCT CONVERT(p.person USING utf8mb4) COLLATE utf8mb4_bin) > 1;
```

Un octroi fait à l'une de deux personnes pendant que l'autre avait un crédit est allé à ce crédit, et y reste : la
migration ne peut pas savoir à qui il est. Les mouvements qui nomment une commande le disent ; listez-les aussi
**avant** la migration, puis corrigez ce qui est allé à la mauvaise personne :

```sql
SELECT i.id, i.holder, o.customer, m.id AS movement, m.order_number, m.amount
FROM phil_commerce_stored_value_movement m
    JOIN phil_commerce_stored_value_instrument i ON i.id = m.instrument
    JOIN phil_commerce_order o ON o.number = m.order_number
WHERE i.holder = o.customer AND CAST(i.holder AS BINARY) <> CAST(o.customer AS BINARY);
```

### Les moments en UTC

Jusqu'à la 0.3, `occurred_at`, `opened_at` et `issued_at` gardaient l'heure locale du moment donné, sans son fuseau. Ils
sont désormais écrits, comparés et relus en UTC ; le type SQL est le même, et le schéma ne change pas. Si PHP et
l'horloge de l'application étaient en UTC, il n'y a rien à faire. Sinon, convertissez les lignes une seule fois, dans
une migration Doctrine de l'application, boutique fermée et avant que le nouveau code écrive quoi que ce soit, en
donnant le fuseau dans lequel les moments étaient écrits — `America/Toronto` ici :

```sql
-- MySQL and MariaDB: named zones need the time zone tables (mysql_tzinfo_to_sql).
UPDATE phil_commerce_stored_value_movement SET occurred_at = CONVERT_TZ(occurred_at, 'America/Toronto', 'UTC');
UPDATE phil_commerce_stored_value_instrument SET opened_at = CONVERT_TZ(opened_at, 'America/Toronto', 'UTC');
UPDATE phil_commerce_stored_value_batch SET issued_at = CONVERT_TZ(issued_at, 'America/Toronto', 'UTC');

-- PostgreSQL
UPDATE phil_commerce_stored_value_movement SET occurred_at = (occurred_at AT TIME ZONE 'America/Toronto') AT TIME ZONE 'UTC';
UPDATE phil_commerce_stored_value_instrument SET opened_at = (opened_at AT TIME ZONE 'America/Toronto') AT TIME ZONE 'UTC';
UPDATE phil_commerce_stored_value_batch SET issued_at = (issued_at AT TIME ZONE 'America/Toronto') AT TIME ZONE 'UTC';
```

- **Sans les tables de fuseaux horaires, `CONVERT_TZ` rend `NULL`** : `SELECT CONVERT_TZ('2026-01-01',
  'America/Toronto', 'UTC');` doit d'abord répondre une date.
- **Jamais deux fois** : une seconde exécution déplace encore chaque moment.
- La nuit où l'on recule les horloges, une heure se produit deux fois, et une heure locale enregistrée ne dit pas
  laquelle c'était : une ligne de cette heure peut finir avec une heure d'écart.
- Des lignes écrites dans deux fuseaux se distinguent par une condition que seule l'application connaît.

`expires_at` n'est pas converti : le jour où une carte expire est celui qui lui a été donné.
