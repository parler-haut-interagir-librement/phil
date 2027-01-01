<!-- phil-dev source-sha256=8797e3440750ebd914332c9b43555581326a674e4f4a80aa7470fdfe133ec453 -->
# Installation

| Prérequis | Contrainte | Pourquoi |
|---|---|---|
| PHP | `>=8.5` | Le minimum déclaré |
| `phil/api-contract` | `^0.2@dev` | Le contrat : problèmes et signaux |
| `phil/idempotency` | `^0.3@dev` | Les clés, les empreintes, la garde et ses stockages |
| `symfony/dependency-injection`, `symfony/config` | `^8.2` | La classe du bundle et sa configuration |
| `symfony/http-foundation`, `symfony/http-kernel` | `^8.2` | Les écouteurs et les attributs |
| `psr/clock` | `^1.0` | Le moment où une clé expire, où un signal est vu ; le service `clock` du conteneur, que FrameworkBundle enregistre dès que `symfony/clock` est installé |
| `doctrine/dbal`, `doctrine/orm`, DoctrineBundle | facultatif | Les clés d'idempotence dans une table |
| `symfony/lock`, un pool de cache | facultatif | Les clés d'idempotence plutôt dans un pool de cache |
| `symfony/http-client` | facultatif | Les obsolescences des API qu'appelle l'application |
| `psr/cache`, `psr/log` | facultatif | Le registre de ces obsolescences, l'avertissement |
| `ext-uri` | `*` | Le chemin d'une URL qu'appelle le client HTTP, lu par l'analyseur d'URL WHATWG de PHP |
| `symfony/console` | facultatif | `phil:api-contract:deprecations`, `phil:api-contract:purge-idempotency` et `phil:api-contract:verify` |
| `symfony/yaml` | facultatif | Un document OpenAPI écrit en YAML |
| `symfony/security-core` | facultatif | Les clés d'idempotence rattachées à l'utilisateur et au client d'API ; sans lui, tout appelant est anonyme |
| `phil/tenancy-bundle` | facultatif | Les clés d'idempotence rattachées au locataire actif |

```bash
composer require phil/api-contract-bundle:^0.3@dev
```

```php
// config/bundles.php
return [
    // ...
    Phil\ApiContractBundle\PhilApiContractBundle::class => ['all' => true],
];
```

Avec DoctrineBundle, le bundle ajoute la table `phil_idempotency` de `phil/idempotency` au schéma de sa connexion :
créez-la avec une migration.

```bash
bin/console doctrine:migrations:diff
```
