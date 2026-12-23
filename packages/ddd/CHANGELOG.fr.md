<!-- phil-dev source-sha256=d794e9e246ce9251a1b6f13a3329653a41ce7524bc5e8256e95296f8be69b584 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/ddd` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Unreleased

La prochaine version est la 0.1.1-alpha.

### Modifié

- `Identifier::fromString()` analyse une chaîne acceptée une seule fois au lieu de deux, et prend deux fois moins de
  temps : une rangée lue d'une colonne UUID native, un paramètre de route ou un identifiant du corps d'une requête
  coûte d'autant moins. Ce qu'elle accepte, ce qu'elle refuse et ses messages ne changent pas ; un refus prend environ
  1 µs de plus.

## 0.1.0-alpha - 2026-12-18

Le noyau de `phil/ddd-bundle` 0.4, sans Symfony, pour qu'une bibliothèque qui modélise un domaine puisse l'exiger.

### Ajouté

- `Identifier`, la base des identifiants d'agrégat UUIDv7 que l'appelant génère, dans `Phil\Ddd\Identifier`.
- `DomainError` et `InvalidValue`, dans `Phil\Ddd\Exception`, et `DomainEvent`, dans `Phil\Ddd\Event`.
- `Command`, `Query`, `CommandBus` et `QueryBus`, dans `Phil\Ddd\Bus` : les messages et les ports des deux bus.
- `#[SharedContract]` et `#[IntegrationEvent]`, dans `Phil\Ddd\Attribute`, et l'extension PHPStan `extension.neon`,
  déclarée pour `phpstan/extension-installer`, avec `IntegrationEventRule` et `SharedContractRule` dans
  `Phil\Ddd\PHPStan` : un événement d'intégration est `final readonly`, plat, avec un `eventId` et un `occurredAt` ; un
  contrat partagé est une interface.
