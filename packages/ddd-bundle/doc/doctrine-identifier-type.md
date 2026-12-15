# The Doctrine identifier type

`Phil\DddBundle\Infrastructure\Doctrine\IdentifierType` is the DBAL type of an identifier: one concrete identifier
class per column, stored in 16 bytes on every platform. One instance stands for one identifier class, which it
receives in its constructor.

**Optional.** `doctrine/dbal` and `doctrine/doctrine-bundle` are `suggest`s of the bundle, with a `conflict` below DBAL
4.6 and DoctrineBundle 3.4. An application without Doctrine never loads `Infrastructure\Doctrine`.

## With DoctrineBundle

The bundle does the registration. A column typed with an identifier class names no type:

```php
#[ORM\Id]
#[ORM\Column]
private OrderId $id;

#[ORM\Column(nullable: true)]
private ?OrderId $parentId = null;
```

When the container compiles:

1. **The identifier classes are found.** Every concrete subclass of `Identifier` that the container scans with
   autoconfiguration carries the `phil_ddd.identifier` resource tag, which also keeps it out of the services.
2. **One type per class is registered.** Each class becomes an `IdentifierType` service, `new IdentifierType(OrderId::class)`,
   tagged `doctrine.dbal.type` under the name of the class (`App\Ordering\Domain\OrderId`). DoctrineBundle registers
   it with each connection before the first one opens.
3. **The properties are mapped.** A typed field mapper of the ORM, chained after the application's, maps a property
   typed with an identifier class to the type of that class. A column that names its `type` keeps it.

A tagged class that is not a concrete subclass of `Identifier` stops the compilation, with the class in the message.

### Identifiers in an excluded domain

A domain folder that the service configuration excludes is not scanned, and its identifiers are not found. Declare them
as a resource of their own: autoconfiguration tags them, and none becomes a service.

```yaml
# config/services.yaml
services:
    _defaults:
        autowire: true
        autoconfigure: true

    App\:
        resource: '../src/'
        exclude:
            - '../src/*/Domain/'

    # The identifiers of the domains: one Doctrine type each.
    app.identifiers:
        namespace: App\
        resource: '../src/*/Domain/**/*Id.php'
```

### Identifiers of a bundle

A bundle tags the identifiers it maps itself, since the application does not scan its classes:

```php
$container->services()
    ->set(ListingId::class)
    ->resourceTag(IdentifierTypesPass::TAG);
```

### One mapper for every bundle

The mapper is the ORM's `DefaultTypedFieldMapper`, under the service id `phil.doctrine.typed_field_mapper`, and
`TypedColumnsPass` fills it. Other bundles that map their value objects the same way add their classes to this mapper
rather than chaining one each. A class mapped to two different types stops the compilation, and a type no connection
registers is never mapped; a bundle that registers its type itself when the kernel boots names instead the boolean
container parameter that says it does.

## Without DoctrineBundle

Register one instance per identifier class before the first connection, under the name of the class, and name the
type on the column:

```php
use Doctrine\DBAL\Types\Type;

Type::getTypeRegistry()->register(OrderId::class, new IdentifierType(OrderId::class));
```

```php
#[ORM\Column(type: OrderId::class)]
private OrderId $id;
```

Map entities and embeddables with Doctrine attributes, on the models of the domain (`<Context>\Domain\Model`), never
with XML or YAML mapping files: `Doctrine\ORM\Mapping` is the only Doctrine the domain admits, and the mapping sits
next to the model that it describes. A DBAL type of the application lives in `Infrastructure/Doctrine/Type` and a
column names it by its string; an identifier class is a domain class, so naming it as the type adds no dependency.
See [Maker commands](maker.md#doctrine-mapping).

## The column, platform by platform

| Platform | Column | Value sent and read |
|---|---|---|
| PostgreSQL | `UUID` | the canonical string, `0192f3c4-…` |
| SQL Server | `UNIQUEIDENTIFIER` | the canonical string |
| MySQL 8, MariaDB | `BINARY(16)` | the 16 raw bytes |
| SQLite | `BLOB` | the 16 raw bytes |

A platform counts as native when its GUID declaration is anything but the `CHAR(36)` fallback DBAL uses for
platforms without a UUID type. On the others, the column is a fixed 16-byte binary, whatever `length` the mapping
asks for.

- **Never a `CHAR(36)`.** Thirty-six characters compared as text waste space and index pages. The raw bytes of a
  UUIDv7 keep its time order in a byte-wise index, so inserts append to the index instead of splitting it.
- **Raw SQL on a binary platform compares bytes.** In a hand-written query on MySQL 8, compare the column with
  `UUID_TO_BIN(?)`, not with the string. A DQL or DBAL parameter goes through the type when the type is named
  (`$connection->fetchAssociative($sql, [$id], [OrderId::class])`, or the class as the type in DQL `setParameter()`).
- **Changing platform changes the column.** Moving a schema from PostgreSQL to MySQL, or back, is a data migration
  (`uuid` to `BINARY(16)`), not a configuration change.
- **Schema diffs are stable.** A column introspected back from the database declares the same SQL as the type that
  created it, so a migration diff finds nothing to change (tested against MySQL 8 and PostgreSQL).

## Conversions

| Direction | Input | Result |
|---|---|---|
| To the database | `null` | `null` |
| To the database | an identifier of exactly the class the constructor received | the canonical string on a native platform, 16 raw bytes otherwise |
| To the database | an identifier of another class, a UUID string, raw bytes, any other value | `Doctrine\DBAL\Types\Exception\InvalidType` |
| To PHP | `null` | `null` |
| To PHP | a string holding a UUIDv7 in the column's form | an instance of the column's identifier class |
| To PHP | a value that is not a string | `ValueNotConvertible` naming the PHP type |
| To PHP | a UUID of another version, or text that is not a UUID | `ValueNotConvertible`, with the domain's `InvalidValue` as previous exception |
| To PHP, binary platform | anything but exactly 16 bytes | `ValueNotConvertible` whose message gives the length (`"15 bytes"`), never the raw value |

## Design decisions

- **The class is the type name.** It is unique without a naming scheme, and a reader of the mapping or of a query sees
  which class the column holds.
- **One type per identifier class, not one type for all.** A shared type would read every column back as the same
  class, and an `OrderId` could come out of a `customer_id` column unnoticed. Here the column decides the class:
  a value of another identifier class is refused on the way in even when it carries a valid UUIDv7, and the
  check is on the exact class, as `Identifier::equals()` reads it.
- **Strings are refused on the way in.** Only identifier objects are stored, so that a parameter cannot bypass the
  class check.
- **A value read back must be a UUIDv7.** The refusal is a DBAL conversion error rather than a domain error: it
  says the column holds a value no code of the application wrote.
- **Design reference.** The native-or-binary choice follows the model of `AbstractUidType` from Symfony's Doctrine
  bridge, and the chained mapper follows the one Symfony registers for `DatePoint`. Unlike it, this type is bound to one identifier class, accepts no string, and refuses any UUID that is
  not a v7.

## Public API

| Member | Role |
|---|---|
| `IdentifierType::__construct(string $identifierClass)` | The type of one identifier class; `InvalidArgumentException` when the class is not a concrete subclass of `Identifier` |
| `IdentifierType::accepts(string $class): bool` | Whether the class can be the identifier class of a type |
| `IdentifierType::identifierClass(): string` | The identifier class, `class-string<T>`, which is also the type name the bundle registers |
| `IdentifierType::getSQLDeclaration(array $column, AbstractPlatform $platform): string` | The native GUID declaration, or a fixed 16-byte binary |
| `IdentifierType::convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string` | As in the conversion table |
| `IdentifierType::convertToPHPValue(mixed $value, AbstractPlatform $platform): ?Identifier` | As in the conversion table, typed `?T` for static analysis |
| `IdentifierTypesPass::TAG` | `phil_ddd.identifier`, the resource tag of the identifier classes |
| `TypedColumnsPass::MAPPER` | `phil.doctrine.typed_field_mapper`, the shared typed field mapper |
