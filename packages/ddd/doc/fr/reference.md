<!-- phil-dev source-sha256=42ba393448be245281f708219f6e043c6bcad4d3f62b7c56a0d7f47260304779 -->
# Référence

Chaque type public de la bibliothèque. Tous sont implémentés et testés, sauf si l'état dit autre chose.

## `Phil\Ddd`

Ne dépend que de `symfony/uid`.

| Type | Nature | Rôle | État |
|---|---|---|---|
| `Identifier\Identifier` | `abstract readonly class`, `Stringable` | Base des identifiants d'agrégat : UUIDv7, `generate()`, `fromString()`, `fromUuid()`, `equals()` par classe et par valeur, `toString()` | Implémenté |
| `Event\DomainEvent` | interface | Un fait passé dans un contexte : `occurredAt()` | Implémenté |
| `Exception\DomainError` | interface, étend `Throwable` | Ce que lève le domaine | Implémenté |
| `Exception\InvalidValue` | `final class`, `InvalidArgumentException` et `DomainError` | Un objet-valeur a refusé sa construction : `because(string $reason)` | Implémenté |
| `Attribute\SharedContract` | attribut, sur un type de classe | Marque une interface qu'un autre contexte peut appeler | Implémenté |
| `Attribute\IntegrationEvent` | attribut, sur un type de classe | Marque un événement plat qu'un autre contexte écoute | Implémenté |
| `Bus\Command` | interface marqueur | Une intention de changer l'état ; ne retourne rien | Implémenté |
| `Bus\Query` | interface marqueur, `@template TResult` | Une question posée au modèle de lecture | Implémenté |
| `Bus\CommandBus` | port | `dispatch(Command): void`, lève `DomainError` | Implémenté ; adaptateurs dans phil/ddd-bundle |
| `Bus\QueryBus` | port | `ask(Query): mixed`, typé `TResult` | Implémenté ; adaptateurs dans phil/ddd-bundle |

## `Phil\Ddd\PHPStan`

Chargé par PHPStan seul, par `extension.neon` ; demande `phpstan/phpstan`.

| Type | Nature | Rôle | État |
|---|---|---|---|
| `IntegrationEventRule` | `final class`, `Rule` de PHPStan | La forme d'un `#[IntegrationEvent]` | Implémenté |
| `SharedContractRule` | `final class`, `Rule` de PHPStan | `#[SharedContract]` sur les interfaces seulement | Implémenté |

## Erreurs PHPStan

| Identifiant | Refuse |
|---|---|
| `philDdd.integrationEventNotFinalReadonly` | Un événement d'intégration qui n'est pas `final readonly` |
| `philDdd.integrationEventProperty` | Une propriété qui n'est pas un `Identifier`, un scalaire ou un `DateTimeImmutable`, nullable ou non, ou un tableau de ceux-ci |
| `philDdd.integrationEventId` | Aucune propriété `eventId` typée avec un `Identifier` |
| `philDdd.integrationEventOccurredAt` | Aucune propriété `occurredAt` typée `DateTimeImmutable` |
| `philDdd.sharedContractNotInterface` | `#[SharedContract]` sur une classe, une énumération ou un trait |
