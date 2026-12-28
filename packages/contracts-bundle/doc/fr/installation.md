<!-- phil-dev source-sha256=605dfa7624f8704d4b278e7ab80ab914510e12a8c36fe88ba91bfeb4009f18dd -->
# Installation

```sh
composer require phil/contracts-bundle
```

Enregistrez ensuite le bundle dans `config/bundles.php`, après DoctrineBundle :

```php
Phil\ContractsBundle\PhilContractsBundle::class => ['all' => true],
```

Le paquet exige PHP 8.5 ou plus récent, Symfony 8.2 ou plus récent et Doctrine ORM 3.8 ou plus récent. Sans
DoctrineBundle, le bundle n'enregistre aucun service : une application qui stocke ses contrats autrement les déclare
elle-même, avec son propre `ContractRepository`.

## Les tables

Avec DoctrineBundle, le bundle mappe ses modèles du Domain — `phil_contract`, `phil_contract_signer` et
`phil_contract_journal` — et Doctrine Migrations les génère avec ceux de l'application :

```sh
bin/console doctrine:migrations:diff
```

### Collation des clés

**Les clés se comparent octet par octet**, comme PHP les compare : les contrats et les signatures d'`Ann` ne sont jamais
ceux d'`ann`. `BinaryKeysListener` donne à ces champs la collation binaire quand l'ORM charge leurs métadonnées sur
MySQL ou MariaDB ; le mappage lui-même reste le même sur toutes les plateformes.

| Table | Colonnes en `utf8mb4_bin` sur MySQL et MariaDB |
|---|---|
| `phil_contract` | `party` |
| `phil_contract_signer` | `reference` |

Sur MySQL et MariaDB, ces colonnes prennent le jeu de caractères `utf8mb4` et la collation `utf8mb4_bin` : la collation
par défaut de MySQL 8, `utf8mb4_0900_ai_ci`, ignore la casse et les accents. PostgreSQL et SQLite comparent déjà les
octets : leurs colonnes gardent la valeur par défaut.

### Mise à niveau depuis 0.1

Avant la 0.2, ces colonnes gardaient la collation par défaut de la connexion sur MySQL et MariaDB.
`doctrine:migrations:diff` écrit la migration qui les amène à `utf8mb4_bin` ; exécutez-la avec
`doctrine:migrations:migrate`. Elle a été essayée sur MySQL 8.4 et MariaDB 11.8. Le serveur réécrit les tables et
retient les écritures pendant ce temps : choisissez un moment calme pour les grandes. Chaque ligne est gardée. Sur
PostgreSQL et SQLite, le diff n'a rien à écrire.

**Ce que la collation avait déjà confondu reste à réparer.** Un export des données d'`ann` fait avant la migration
contenait aussi les contrats et les signatures d'`Ann` : s'il a été remis, traitez-le comme une divulgation. Les tables
elles-mêmes n'ont rien mêlé : chaque contrat a gardé sa partie. Une application qui écrivait une même personne de deux
façons, comme `Ann` et `ann`, en a maintenant deux : ramenez les lignes à une seule écriture avant la migration.

`utf8mb4_bin` ignore les espaces à la fin d'un texte. Le bundle compare les parties et les références des signataires
avec leur longueur, pour qu'`ann` suivi d'une espace n'exporte jamais ce qui est à `ann`.

## La commande quotidienne

Les rappels, les expirations et les échéances passent une fois par jour, par cron ou Symfony Scheduler :

```sh
bin/console phil:contracts:follow-up
```

## L'envoi des liens

Le bundle n'envoie aucun courriel : l'application écoute `SignatureRequested` et envoie au signataire un lien vers sa
propre page de signature, construit avec le jeton de l'événement. La page appelle `Contracts::open()`, montre le
document, puis appelle `Contracts::sign()` ou `Contracts::decline()` ; voir [Contrats](contracts.md).

## Paquets facultatifs

| Paquet | Ce qu'il ajoute |
|---|---|
| symfony/console | La commande `phil:contracts:follow-up`. |
| phil/privacy-bundle | Les contrats et les signatures dans la demande d'accès d'une personne. |
