<!-- phil-dev source-sha256=31fe780ccc785759bcd31c70891fa9c8fb69ce040565dbe9234624a99996aa09 -->
# Equipment rental bundle

**La location d'équipement dans Symfony : locations et stock verrouillés ensemble dans votre base de données, pages de comptoir pour les remises et les retours, dépôts et frais de retard.**

phil/equipment-rental-bundle est un bundle Symfony autour de
[phil/equipment-rental](https://github.com/parler-haut-interagir-librement/equipment-rental), qui porte les règles, et de
[phil/stockroom-bundle](https://github.com/parler-haut-interagir-librement/stockroom-bundle), qui porte les pièces.

## État

Les magasins sont testés sur SQLite, MySQL, MariaDB et PostgreSQL, et les pages au moyen d'un kernel. Aucune page n'a
encore été ouverte dans un navigateur, au clavier ou avec un lecteur d'écran.

| Partie | État |
|---|---|
| Les locations, l'équipement et les lots dans neuf tables, verrouillés avec le stock | Réalisé et testé |
| Les pages du comptoir, de l'équipement et des lots | Réalisé et testé |
| La page des locations d'une personne, en lecture seule | Réalisé et testé |
| Les dépôts retenus par un fournisseur de paiement ou notés à la main | Réalisé et testé |
| Les accessoires d'une salle de `phil/reservation-bundle` | Réalisé et testé |
| L'export et l'effacement de `phil/privacy-bundle` | Réalisé et testé |
| Les commandes des tables, des retenues et de la conservation | Réalisé et testé |

La demande faite par la personne elle-même arrive dans la prochaine version, et les photos des pièces plus tard :
celle-ci garde une note.

## Documentation

| Document | Ce qu'il couvre |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, les tables, les pages et les deux commandes planifiées. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec un exemple. |
| [Comptoir](doc/fr/counter.md) | Les pages, leurs rôles, et ce que fait chaque geste. |
| [Stockage](doc/fr/storage.md) | Les tables, le verrou et ses limites. |
| [Intégrations](doc/fr/integrations.md) | Les fournisseurs de paiement, les salles et leurs accessoires. |
| [Vie privée](doc/fr/privacy.md) | Ce qui est gardé d'une personne, son export, son effacement et sa conservation. |
| [Points d'extension](doc/fr/extension-points.md) | Les interfaces, l'étiquette et les événements. |
| [Tests](doc/fr/testing.md) | Les tests du bundle, et les serveurs que lisent ses tests d'intégration. |
| [Référence](doc/fr/reference.md) | Les classes publiques, les routes et les commandes. |

## Démarrage rapide

Louez deux caméras pour une journée, en code :

```php
$rental = $rentalDesk->book(
    Selection::of('camera', 2),
    new Interval(new DateTimeImmutable('2027-01-05 09:00'), new DateTimeImmutable('2027-01-05 17:00')),
    'card-1042',
);
```

Ou ouvrez `/rental/counter`, une fois les routes [montées](doc/fr/installation.md).

## Prérequis

PHP 8.5 ou plus récent avec `intl`, et Symfony 8.2 ou plus récent. Les locations sont gardées sur la connexion Doctrine
DBAL de `phil/stockroom-bundle` : MySQL, MariaDB, PostgreSQL ou SQLite.

## Contribuer

Les contributions sont bienvenues sur le monodépôt PHIL : lisez le [guide de contribution](CONTRIBUTING.fr.md) et le
[code de conduite](CODE_OF_CONDUCT.fr.md). Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.fr.md), jamais dans une issue publique.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir
[LICENSE](LICENSE).
