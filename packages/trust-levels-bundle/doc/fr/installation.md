<!-- phil-dev source-sha256=47e7ec39d756095d5de5d3f19c2bf4fb3abb469083d2d8ccb06005198da89ca6 -->
# Installation

```sh
composer require phil/trust-levels-bundle
```

Avec Symfony Flex, la recette enregistre le bundle, copie `config/packages/phil_trust_levels.yaml` — l'échelle par
défaut, tous les membres évalués chaque jour, la clé des pseudonymes lue dans `TRUST_PSEUDONYMS_KEY` — et ajoute cette
variable, vide, à `.env`. Mettez la clé dans `.env.local` ou dans le coffre des secrets, au moins 32 octets aléatoires :

```sh
php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'
bin/console secrets:set TRUST_PSEUDONYMS_KEY
```

Le service `Pseudonyms` refuse une clé de moins de 32 octets à sa première utilisation. Sans Flex, enregistrez le
bundle dans `config/bundles.php` :

```php
Phil\TrustLevelsBundle\PhilTrustLevelsBundle::class => ['all' => true],
```

Le paquet exige PHP 8.5 ou une version plus récente, Symfony 8.2 ou une version plus récente et Doctrine DBAL 4.6 ou
une version plus récente. Il installe `phil/trust-levels`, `symfony/clock`, `symfony/config` et
`symfony/dependency-injection`.

## Paquets facultatifs

Chaque partie est branchée quand son paquet est installé, et laissée de côté sinon :

| Paquet | Ce qu'il apporte |
|---|---|
| `doctrine/orm` | Les deux tables dans le schéma que génère l'ORM, pour que `doctrine:migrations:diff` les crée |
| `symfony/lock` | Un verrou par membre, pour que deux processus ne changent jamais le même membre en même temps |
| `symfony/messenger` | Les messages `EvaluateMember` et `EvaluateAllMembers`, et leurs handlers |
| `symfony/scheduler` | L'horaire `phil_trust_levels`, qui évalue périodiquement tous les membres |
| `symfony/console` | La commande `phil:trust-levels:evaluate` |
| `phil/moderation-bundle` | Les membres de confiance pour masquer un contenu, donnés par leur niveau |
| `phil/privacy-bundle` | Le niveau, les fixations et les pseudonymes d'un membre dans l'exportation et l'effacement de ses données |
| `phil/notifications-bundle` | Un avis au membre dont le niveau a monté ou baissé |

## Les tables

Avec le magasin `doctrine` par défaut, le bundle garde ses données dans deux tables de la connexion DBAL `default`,
`phil_trust_member` et `phil_trust_pseudonym`. Avec doctrine/orm installé, générez la migration :

```sh
bin/console doctrine:migrations:diff
bin/console doctrine:migrations:migrate
```

Sans l'ORM, créez-les à partir de `TrustTables::configure()`, comme le montre [Stockage](storage.md).

## L'activité

Les évaluations ont besoin de la mesure que l'application fait de ses membres : implémentez `ActivitySourceInterface` et
nommez le service sous `evaluation.activity_source`, comme l'explique [Évaluations](evaluations.md). D'ici là, les
niveaux ne changent qu'à la main.
