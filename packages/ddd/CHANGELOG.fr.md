<!-- phil-dev source-sha256=b419c60f6cccf6e1ebc80aa36c2575098b2f9b23f930ae5ae2fc9c2792e799f5 -->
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
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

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
