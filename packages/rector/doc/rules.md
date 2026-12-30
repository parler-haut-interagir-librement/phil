# Rules

Each rule runs when the installed version of its package is the one below or a later one.

| Package | From | What changes | Set |
|---|---|---|---|
| `phil/ddd-bundle` | 0.5 | The types moved to `phil/ddd` take their new names; a handler that implements `CommandHandler` or `QueryHandler` carries `#[AsCommandHandler]` or `#[AsQueryHandler]` | `DDD_BUNDLE` |
| `phil/commerce-consignment-bundle` | 0.3 | `InvalidValue` is the one of `phil/ddd` | `COMMERCE_CONSIGNMENT_BUNDLE` |
| `phil/data-table-bundle` | 0.2 | `SortDirection::Asc` and `Desc` are PHP's `\SortDirection::Ascending` and `Descending` | `DATA_TABLE_BUNDLE` |
| `phil/doctrine-behaviours-bundle` | 0.3 | `BinaryKeysListener` is the one of `phil/doctrine-behaviours` | `DOCTRINE_BEHAVIOURS_BUNDLE` |
| `phil/enums` | 0.4 | `SortDirection` is PHP's `\SortDirection` | `ENUMS` |
| `phil/identity-provider-bundle` | 0.5 | `SigningAlgorithm::EdDSA` is `Ed25519` | `IDENTITY_PROVIDER_BUNDLE` |
| `phil/identity-provider-bundle` | 0.6 | The types of the passkeys are the ones of `phil/webauthn` | `IDENTITY_PROVIDER_BUNDLE` |
| `phil/identity-provider-bundle` | 0.8 | `InvalidValue` is the one of `phil/ddd` | `IDENTITY_PROVIDER_BUNDLE` |
| `phil/paged-media` | 0.1.2 | `GotenbergFailure::$trace` is `$traceId` | `PAGED_MEDIA` |
| `tilttek/exchange` | 0.3 | `Reservation::spendingKey()` is `holdKey()` | `TILTTEK_EXCHANGE` |

## What stays to do by hand

Rector rewrites PHP. The upgrade notes of a package (its `UPGRADE.md`, or its changelog) say the rest: YAML and NEON
configuration, templates, migrations, and a method whose arguments or meaning changed.

After the set of `phil/ddd-bundle`:

- Replace the old names in the YAML service definitions, in `phpstan.neon` and in the Deptrac configuration.
- A class that implements `CommandHandler` or `QueryHandler` stays as it is when it is abstract, since an attribute is
  not inherited, or when it carries `#[AsMessageHandler]`: move its options to the new attribute. PHP stops on the
  missing interface, so none goes unseen.

After the sets of `phil/enums` and `phil/data-table-bundle`, replace the methods and the values PHP's enum does not have,
such as `parse()`, `compare()` and `->value`: `Phil\Enums\Sort\SortDirections` has them.
