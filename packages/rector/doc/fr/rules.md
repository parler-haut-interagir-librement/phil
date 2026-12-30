<!-- phil-dev source-sha256=03946debda1c01c1ebbcd7479b59e03689533f7e642c6fba4a23fc89cedd1d53 -->
# Règles

Chaque règle s'applique quand la version installée de son paquet est celle du tableau, ou une plus récente.

| Paquet | Depuis | Ce qui change | Jeu de règles |
|---|---|---|---|
| `phil/ddd-bundle` | 0.5 | Les types passés dans `phil/ddd` prennent leurs nouveaux noms ; un *handler* qui implémente `CommandHandler` ou `QueryHandler` porte `#[AsCommandHandler]` ou `#[AsQueryHandler]` | `DDD_BUNDLE` |
| `phil/commerce-consignment-bundle` | 0.3 | `InvalidValue` est celle de `phil/ddd` | `COMMERCE_CONSIGNMENT_BUNDLE` |
| `phil/data-table-bundle` | 0.2 | `SortDirection::Asc` et `Desc` sont `\SortDirection::Ascending` et `Descending`, de PHP | `DATA_TABLE_BUNDLE` |
| `phil/doctrine-behaviours-bundle` | 0.3 | `BinaryKeysListener` est celui de `phil/doctrine-behaviours` | `DOCTRINE_BEHAVIOURS_BUNDLE` |
| `phil/enums` | 0.4 | `SortDirection` est `\SortDirection`, de PHP | `ENUMS` |
| `phil/identity-provider-bundle` | 0.5 | `SigningAlgorithm::EdDSA` est `Ed25519` | `IDENTITY_PROVIDER_BUNDLE` |
| `phil/identity-provider-bundle` | 0.6 | Les types des clés d'accès sont ceux de `phil/webauthn` | `IDENTITY_PROVIDER_BUNDLE` |
| `phil/identity-provider-bundle` | 0.8 | `InvalidValue` est celle de `phil/ddd` | `IDENTITY_PROVIDER_BUNDLE` |
| `phil/paged-media` | 0.1.2 | `GotenbergFailure::$trace` est `$traceId` | `PAGED_MEDIA` |
| `tilttek/exchange` | 0.3 | `Reservation::spendingKey()` est `holdKey()` | `TILTTEK_EXCHANGE` |

## Ce qui reste à faire à la main

Rector récrit du PHP. Les notes de mise à niveau d'un paquet (son `UPGRADE.md`, ou son journal des modifications) disent
le reste : la configuration en YAML et en NEON, les gabarits, les migrations, et une méthode dont les arguments ou le sens
ont changé.

Après le jeu de `phil/ddd-bundle` :

- Remplacez les anciens noms dans les services définis en YAML, dans `phpstan.neon` et dans la configuration de Deptrac.
- Une classe qui implémente `CommandHandler` ou `QueryHandler` reste telle quelle quand elle est abstraite, puisqu'un
  attribut ne s'hérite pas, ou quand elle porte `#[AsMessageHandler]` : déplacez ses options dans le nouvel attribut. PHP
  s'arrête sur l'interface disparue : aucune ne passe inaperçue.

Après les jeux de `phil/enums` et de `phil/data-table-bundle`, remplacez les méthodes et les valeurs que l'enum de PHP n'a
pas, comme `parse()`, `compare()` et `->value` : `Phil\Enums\Sort\SortDirections` les a.
