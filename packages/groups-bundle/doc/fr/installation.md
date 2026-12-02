<!-- phil-dev source-sha256=83685711e2ad749c06897c9ab7c8215297a2d26767ebd42deef7baac50a935ea -->
# Installation

```sh
composer require phil/groups-bundle
```

Enregistrez ensuite le bundle dans `config/bundles.php` :

```php
Phil\GroupsBundle\PhilGroupsBundle::class => ['all' => true],
```

Le paquet exige PHP 8.5 ou une version plus récente avec `ext-mbstring`, Symfony 8.2 ou une version plus récente, et
Doctrine ORM 3.8 ou une version plus récente pour le dépôt Doctrine.

## Les services que le bundle lit

Le bundle utilise deux services de l'application, tous deux de simples bibliothèques :

| Service | Construit à partir de | Option pour en nommer un autre |
|---|---|---|
| `Phil\Spaces\Spaces` | `phil/spaces` : un `ModuleRegistry` qui compte `GroupModules::meetings()` parmi ses modules, et un dépôt | `spaces` |
| `Phil\TrustLevels\TrustLevels` | `phil/trust-levels` : une échelle, un dépôt et une horloge | `creation.trust_levels` |

```yaml
# config/services.yaml
services:
    Phil\Spaces\ModuleRegistry:
        arguments:
            - ['@app.module.meetings', '@app.module.forum']
    app.module.meetings:
        class: Phil\Spaces\ModuleDefinition
        factory: ['Phil\GroupsBundle\Application\GroupModules', 'meetings']
    Phil\Spaces\Spaces:
        arguments: ['@Phil\Spaces\ModuleRegistry', '@app.space_store', '@?event_dispatcher']
```

`TrustLevels` n'est nécessaire que tant que `creation.privilege` est réglé, ce qu'il est par défaut. Une application
sans niveaux de confiance règle `creation.privilege: ~` ou nomme sa propre politique dans `creation.policy`.

## Les tables

Avec Doctrine, le bundle ajoute son mapping par attributs à l'ORM et garde quatre tables : `phil_groups_group`,
`phil_groups_membership`, `phil_groups_meeting` et `phil_groups_attendance`. Générez la migration avec Doctrine
Migrations comme pour les entités de l'application.
