<!-- phil-dev source-sha256=3d5fd7cdf8b4b9e23e0820c46dccfa8c66db63caa17e0ac1ebe4dbe2dc8d04de -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/ddd` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

Le noyau de `phil/ddd-bundle` 0.4, sans Symfony, pour qu'une bibliothèque qui modélise un domaine puisse l'exiger.

### Ajouté

- `Identifier`, la base des identifiants d'agrégat UUIDv7 que l'appelant génère, dans `Phil\Ddd\Identifier`.
- `DomainError` et `InvalidValue`, dans `Phil\Ddd\Exception`, et `DomainEvent`, dans `Phil\Ddd\Event`.
- `Command`, `Query`, `CommandBus` et `QueryBus`, dans `Phil\Ddd\Bus` : les messages et les ports des deux bus.
- `#[SharedContract]` et `#[IntegrationEvent]`, dans `Phil\Ddd\Attribute`, et l'extension PHPStan `extension.neon`,
  déclarée pour `phpstan/extension-installer`, avec `IntegrationEventRule` et `SharedContractRule` dans
  `Phil\Ddd\PHPStan` : un événement d'intégration est `final readonly`, plat, avec un `eventId` et un `occurredAt` ; un
  contrat partagé est une interface.
