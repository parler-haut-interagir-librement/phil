<!-- phil-dev source-sha256=df684852776939af9f5591dc5c4fde73705143b54c4866329670e53b1908e4cf -->
# Installation

```sh
composer require phil/secrets-rotation
```

Le paquet exige PHP 8.5 ou une version plus récente avec `ext-sodium`, une implémentation de `psr/clock` et, pour
entendre ses événements, une de `psr/event-dispatcher`.

## Construire l'inventaire et le rotateur

Déclarez chaque secret une fois, puis donnez à `Rotator` l'inventaire, un magasin, une horloge et, au besoin, un
répartiteur :

```php
use Phil\SecretsRotation\Inventory;
use Phil\SecretsRotation\RetirementPolicy;
use Phil\SecretsRotation\Rotator;
use Phil\SecretsRotation\SecretDefinition;
use Phil\SecretsRotation\Store\FileKeyRingStore;

$inventory = new Inventory(
    new SecretDefinition('uri-signer', RetirementPolicy::after(new DateInterval('P7D')), new DateInterval('P90D')),
    new SecretDefinition('blocked-pseudonyms', RetirementPolicy::forever(), new DateInterval('P1Y')),
);

$rotator = new Rotator($inventory, new FileKeyRingStore('/var/lib/app/keys'), $clock, $dispatcher);
```

Le rotateur ne garde rien d'un appel à l'autre : une seule instance sert toutes les requêtes d'un worker. Gardez le
répertoire de `FileKeyRingStore` hors de la racine web, lisible par le seul utilisateur qui fait tourner l'application.

## Les premières clés

`initialize()` donne à un secret sa première clé, courante tout de suite, quand le magasin n'en garde aucune ;
`advance()` le fait à sa première exécution. Initialisez chaque secret avant que l'application lise son anneau : `ring()`
refuse un secret dont l'anneau n'est pas encore gardé.
