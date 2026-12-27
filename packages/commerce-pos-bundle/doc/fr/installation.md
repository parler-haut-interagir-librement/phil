<!-- phil-dev source-sha256=668267ba3abb9c510cfee65d4f2c60a3a47d8027b465c0e8f92098b39e0bf381 -->
# Installation

## Prérequis

| Prérequis | Version | Pourquoi |
|---|---|---|
| PHP | 8.5 ou plus récent | Le plancher que le module déclare et sur lequel il est testé |
| `ext-filter` | toute | Lit les options de `phil:commerce-pos:untaxed-sales` |
| `ext-mbstring` | toute | Compte les caractères des noms, des libellés et des notes |
| `phil/commerce-bundle` | ^0.2@dev ou ^0.3@dev | Le noyau : ses commandes, `OrderModifier`, ses paiements et `PaymentGateway`, et l'ajustement `Tip` |
| `phil/ddd-bundle` | ^0.1@dev | `InvalidValue` et `DomainError` |
| `phil/money` | ^0.1@dev | L'argent comptant, les paiements, les rapports |
| `doctrine/orm` | ^3.7 | Les attributs de correspondance des douze entités, et l'adaptateur du dépôt |
| `psr/clock` | ^1.0 | Le moment où une vente hors ligne est importée |
| `symfony/http-foundation` | ^8.2 | Les contrôleurs auxquels les caisses envoient les ventes hors ligne et les processeurs leurs notifications |
| `symfony/polyfill-php86` | ^1.37 | `SortDirection` de PHP, que les requêtes du dépôt passent à l'ORM, sur PHP 8.5 |
| `symfony/uid` | ^8.2 | Les identifiants des sessions et des mouvements |
| `symfony/dependency-injection`, `symfony/config` | ^8.2 | La classe du bundle et son arbre de configuration |
| `@hotwired/stimulus` | ^3.0, celui de l'application | Le contrôleur de la file d'attente hors ligne |
| `symfony/password-hasher`, `symfony/rate-limiter` | ^8.1, ^8.2, suggérés | Le changement de caissier par NIP, quand il est activé |
| `symfony/asset-mapper`, `symfony/stimulus-bundle` | ^8.2, ^3.7, suggérés | Servir et enregistrer le contrôleur Stimulus |

## Installer

```sh
composer require phil/commerce-bundle phil/commerce-pos-bundle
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
    Phil\CommercePosBundle\PhilCommercePosBundle::class => ['all' => true],
];
```

Enregistré sans le noyau, le module fait échouer la construction du conteneur :

```text
PhilCommercePosBundle is a module of the core of commerce: register PhilCommerceBundle, from phil/commerce-bundle, too.
```

Chaque service lit le stockage du module ainsi que les commandes et les paiements du noyau : avec DoctrineBundle, le
module les enregistre avec son adaptateur Doctrine — générez une migration pour ses treize tables — ; sans lui, rien
n'est enregistré, et l'application déclare les services avec ses propres adaptateurs.

## Configurer

Chaque clé est facultative.

```yaml
# config/packages/phil_commerce_pos.yaml
phil_commerce_pos:
    recorded_methods: [debit, credit]   # methods taken on a terminal that is not connected; never "cash"
    tip_label: 'Tip'                    # how a tip reads on the receipt
    layaway_deposit: 200000             # the deposit of a layaway, in parts per million of the order
    cash_difference_threshold: 500      # the cash over or short, in minor units, the report flags; none by default
    closing:
        blind: false                    # count the drawer without seeing what it should hold
        approval_threshold: 1000        # a difference beyond it, in minor units, waits for an approval; none by default
    terminals:
        method: card_present            # the core's payment method of the connected terminals
        fake: false                     # the fake adapter, for tests and development only
    cashier_pin:
        enabled: false                  # the cashier switch by PIN, off by default
        limiter: limiter.cashier_pin    # the rate limiter factory that bounds the attempts, required when enabled
    qr_payment_methods: [stripe_checkout] # the core's online methods shown as a QR code; none by default
    discount_labels:                    # the labels the scanner reads, by barcode; none by default
        DMG-20: { share: 2000, reason: 'Damaged box' }        # 20 %, in basis points
        LAST-5: { amount: 500, reason: 'Last copy' }          # 5.00, in minor units
    receipt:                            # the words of the thermal receipt
        order: 'Order'
        subtotal: 'Subtotal'
        total: 'Total'
        included: 'Incl.'               # before a tax the prices include
        rounding: 'Rounding'            # the cash rounded to the register's increment
        tendered: 'Tendered'
        change: 'Change'
        you_save: 'You save'
        decimal_separator: '.'          # "." or ","
        methods: { cash: 'Cash' }       # how each payment method reads; a method not named reads as is
```

Le changement de caissier exige un limiteur de débit que l'application déclare, avec `symfony/rate-limiter` :

```yaml
# config/packages/rate_limiter.yaml
framework:
    rate_limiter:
        cashier_pin:
            policy: fixed_window
            limit: 5
            interval: '15 minutes'
```

## Routage

Les caisses envoient leurs ventes hors ligne à une seule URL. Routez les requêtes `POST` vers le contrôleur, derrière
le contrôle d'accès du personnel :

```yaml
# config/routes/pos.yaml
pos_offline_sales:
    path: /register/offline-sales
    methods: [POST]
    controller: Phil\CommercePosBundle\Infrastructure\Http\OfflineSaleController
```

Les processeurs des terminaux connectés envoient leurs notifications à une autre, hors de toute connexion, puisque
chaque adaptateur vérifie la signature :

```yaml
pos_terminal_notifications:
    path: /register/terminal-notifications
    methods: [POST]
    controller: Phil\CommercePosBundle\Infrastructure\Http\TerminalNotificationController
```

## Le contrôleur Stimulus

Le contrôleur est fourni dans `assets/src/`, déclaré dans `assets/package.json` sous le nom `offline-queue`, chargé à la
demande. Avec AssetMapper et StimulusBundle, le module ajoute `assets/src/` aux chemins d'AssetMapper sous
`@phil/commerce-pos-bundle` ; activez le paquet dans `assets/controllers.json`, comme l'écrit Symfony Flex :

```json
{
    "controllers": {
        "@phil/commerce-pos-bundle": {
            "offline-queue": {"enabled": true, "fetch": "lazy"}
        }
    }
}
```

Il se nomme alors `phil--commerce-pos-bundle--offline-queue`. Voir [offline.md](offline.md).

## Mise à niveau vers la 0.6

Sur MySQL et MariaDB, ces colonnes prennent la collation `utf8mb4_bin`, comme les numéros de commande et les clients
de `phil/commerce-bundle` 0.8 :

| Table | Colonnes |
|---|---|
| `phil_commerce_pos_cash_movement` | `by_whom` |
| `phil_commerce_pos_cashier_pin` | `user_identifier` |
| `phil_commerce_pos_held_sale` | `held_by`, `order_number` |
| `phil_commerce_pos_layaway` | `customer`, `order_number` |
| `phil_commerce_pos_line_note` | `line`, `order_number` |
| `phil_commerce_pos_payment` | `order_number` |
| `phil_commerce_pos_sale` | `by_whom`, `order_number` |
| `phil_commerce_pos_session` | `approved_by`, `closed_by`, `opened_by` |

`doctrine:migrations:diff` écrit une seule migration pour ce module et `phil/commerce-bundle` ; exécutez-la avec
`doctrine:migrations:migrate`. Chaque ligne est gardée. Le serveur réécrit les tables et retient les écritures pendant
ce temps : choisissez un moment calme pour les grandes. Sur PostgreSQL et SQLite, la collation ne change rien : le diff
ne contient que les [trois nouvelles colonnes](../../UPGRADE.fr.md#trois-colonnes), qu'il ajoute aussi sur MySQL et MariaDB.

L'ancienne collation prenait `a-1` pour `A-1` : une ligne écrite sous une autre casse que sa commande était trouvée
avec elle, et ne l'est plus après la migration. Listez ces lignes **avant** la migration, et écrivez-y le numéro exact
de la commande. Rien de listé, rien à faire :

```sql
SELECT 'phil_commerce_pos_held_sale.order_number' AS source, o.number, x.order_number FROM phil_commerce_order o
    JOIN phil_commerce_pos_held_sale x ON x.order_number = o.number AND CAST(x.order_number AS BINARY) <> CAST(o.number AS BINARY)
UNION ALL SELECT 'phil_commerce_pos_layaway.order_number' AS source, o.number, x.order_number FROM phil_commerce_order o
    JOIN phil_commerce_pos_layaway x ON x.order_number = o.number AND CAST(x.order_number AS BINARY) <> CAST(o.number AS BINARY)
UNION ALL SELECT 'phil_commerce_pos_line_note.order_number' AS source, o.number, x.order_number FROM phil_commerce_order o
    JOIN phil_commerce_pos_line_note x ON x.order_number = o.number AND CAST(x.order_number AS BINARY) <> CAST(o.number AS BINARY)
UNION ALL SELECT 'phil_commerce_pos_payment.order_number' AS source, o.number, x.order_number FROM phil_commerce_order o
    JOIN phil_commerce_pos_payment x ON x.order_number = o.number AND CAST(x.order_number AS BINARY) <> CAST(o.number AS BINARY)
UNION ALL SELECT 'phil_commerce_pos_sale.order_number' AS source, o.number, x.order_number FROM phil_commerce_order o
    JOIN phil_commerce_pos_sale x ON x.order_number = o.number AND CAST(x.order_number AS BINARY) <> CAST(o.number AS BINARY);
```

Elle prenait aussi `ann` pour `Ann`. Si l'application écrivait la même personne de deux façons, ce qui est à elle se
sépare après la migration : listez ces personnes **avant**, et écrivez l'identifiant que l'application emploie
aujourd'hui. Pour deux personnes différentes, rien à faire :

```sql
SELECT p.person, GROUP_CONCAT(DISTINCT CONVERT(p.person USING utf8mb4) COLLATE utf8mb4_bin) AS spellings FROM (
    SELECT by_whom AS person FROM phil_commerce_pos_cash_movement WHERE by_whom IS NOT NULL
    UNION ALL SELECT user_identifier AS person FROM phil_commerce_pos_cashier_pin WHERE user_identifier IS NOT NULL
    UNION ALL SELECT held_by AS person FROM phil_commerce_pos_held_sale WHERE held_by IS NOT NULL
    UNION ALL SELECT customer AS person FROM phil_commerce_pos_layaway WHERE customer IS NOT NULL
    UNION ALL SELECT by_whom AS person FROM phil_commerce_pos_sale WHERE by_whom IS NOT NULL
    UNION ALL SELECT approved_by AS person FROM phil_commerce_pos_session WHERE approved_by IS NOT NULL
    UNION ALL SELECT closed_by AS person FROM phil_commerce_pos_session WHERE closed_by IS NOT NULL
    UNION ALL SELECT opened_by AS person FROM phil_commerce_pos_session WHERE opened_by IS NOT NULL
) p GROUP BY p.person HAVING COUNT(DISTINCT CONVERT(p.person USING utf8mb4) COLLATE utf8mb4_bin) > 1;
```

Un caissier dont le NIP était refusé parce que l'identifiant d'un autre ne diffère que par la casse n'en a aucun : il
en choisit un après la migration.
