<!-- phil-dev source-sha256=984992856eaa7918ede7972fa1bb8a60819e36b143665e8a28e36b6f27182399 -->
# phil/ownership-transfer

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/ownership-transfer/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/ownership-transfer)

**Confier une page, un cours ou un groupe à un autre membre : une offre qu'il accepte ou refuse, un rôle que l'ancien
propriétaire garde, des transferts imposés par un administrateur, un historique.**

phil/ownership-transfer fait passer une ressource de l'application — une page, un cours, un groupe, une commande — de
son propriétaire à un autre membre, comme un hébergeur de code transfère un dépôt ou un espace partagé transfère un
fichier :

- **Une offre, jamais imposée** : le propriétaire offre la ressource, le destinataire l'accepte ou la refuse dans les
  sept jours (d'une heure à trente jours, au choix de l'application), et le propriétaire peut l'annuler pendant qu'elle
  attend. Une ressource n'est offerte qu'à un membre à la fois ; un membre a au plus cinquante offres en attente.
- **Un rôle gardé** : l'ancien propriétaire peut garder un rôle sur la ressource, comme `editor` ou `viewer`, parmi
  ceux que permet la règle.
- **Imposé par un administrateur** : seuls les administrateurs que nomme la règle déplacent une ressource sans offre,
  et chacun dit pourquoi. Une ressource sans propriétaire peut être donnée ainsi.
- **Une règle qui peut refuser un destinataire**, par exemple celui qui a déjà une commande active, consultée quand
  l'offre est faite et de nouveau quand elle est acceptée.
- **Un historique** : chaque transfert est gardé une fois terminé — accepté, refusé, annulé, expiré ou imposé —, si
  bien que l'historique d'une ressource montre chacun de ses propriétaires et comment elle a changé de mains.

La bibliothèque ne garde jamais la propriété elle-même : le **registre des propriétaires** de l'application dit qui
possède une ressource et la déplace, une fois, avant que le transfert soit enregistré. Demander au propriétaire de
s'authentifier de nouveau avant une offre (le mode sudo de Symfony), prévenir l'ancien propriétaire, rediriger les
anciennes adresses de la ressource et écrire la piste d'audit relèvent de l'application, sur les événements.

C'est une bibliothèque PHP sur `psr/clock`, `psr/event-dispatcher` et `symfony/uid`. Les transferts vivent dans un
magasin derrière une seule interface, en mémoire pour les tests et les scripts. Elle ne garde aucun état entre deux
appels et tourne dans un *worker*.

## État

| Partie | État |
|---|---|
| Offres acceptées, refusées ou annulées ; une offre par ressource ; cinquante offres en attente par membre ; une durée choisie | Implémenté et testé |
| Le rôle que garde l'ancien propriétaire, parmi ceux que permet la règle | Implémenté et testé |
| Transferts imposés par un administrateur, avec une raison ; ressources sans propriétaire | Implémenté et testé |
| Une offre annulée quand son auteur ne possède plus la ressource ; la règle consultée de nouveau à l'acceptation | Implémenté et testé |
| L'expiration, à la lecture et par une tâche planifiée | Implémenté et testé |
| L'historique d'une ressource, les offres qui attendent un membre ou qu'il a faites | Implémenté et testé |
| La règle des transferts et son défaut, administrateurs et rôles nommés | Implémenté et testé |
| Événements aux seuls identifiants ; l'export des données d'un membre ; l'oubli d'un membre ou d'une ressource | Implémenté et testé |
| Magasin et registre des propriétaires en mémoire | Implémenté et testé |
| Un bundle Symfony : magasin Doctrine, mode sudo avant une offre, expiration planifiée, notifications, pages | Pas écrit |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, l'installation, la construction du service. |
| [Transferts](doc/fr/transfers.md) | Offres, réponses, transferts imposés, états, bornes, et comment une application les branche. |
| [Points d'extension](doc/fr/extension-points.md) | Les ports, événements et arguments qu'une application choisit ou remplace. |
| [Tests](doc/fr/testing.md) | Les tests et le banc du paquet, et comment tester du code qui transfère des ressources. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |
| [Mise à niveau](doc/fr/upgrading.md) | D'une version à la suivante. |

## Démarrage rapide

```sh
composer require phil/ownership-transfer
```

```php
use Phil\OwnershipTransfer\InMemoryOwnerRegistry;
use Phil\OwnershipTransfer\InMemoryOwnershipTransferStore;
use Phil\OwnershipTransfer\OwnershipTransfers;
use Phil\OwnershipTransfer\ResourceRef;
use Symfony\Component\Clock\NativeClock;

$owners = new InMemoryOwnerRegistry();
$transfers = new OwnershipTransfers(new InMemoryOwnershipTransferStore(), $owners, new NativeClock());

$group = new ResourceRef('group', '42');
$owners->own($group, 'ana');

$offer = $transfers->offer($group, 'ana', 'bob', 'editor');
$transfers->accept($offer->id, 'bob');

$owners->ownerOf($group);           // bob
$owners->roleOf($group, 'ana');     // editor
```

## Prérequis

PHP 8.5 ou une version plus récente avec `ext-mbstring`.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
