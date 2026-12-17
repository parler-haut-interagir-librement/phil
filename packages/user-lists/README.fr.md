<!-- phil-dev source-sha256=367ea45175a3b847f73970d82ec03d0648a3419ce7e307f9eb9cd535d9691bca -->
# phil/user-lists

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/user-lists/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/user-lists)

**Les listes de membres qu'un membre tient : des joueurs à inviter, des amis dont on lit les publications à part, un
groupe à qui écrire ; privées sauf si on les partage, et jamais annoncées aux membres qui y figurent.**

phil/user-lists garde, pour chaque membre, jusqu'à cent **listes** d'autres membres, chacune avec un titre, une
description et jusqu'à 5 000 membres. Une liste est **privée** par défaut : son propriétaire seul la voit, elle et ses
membres. Le propriétaire peut la **partager** : quiconque a son adresse la voit alors, connecté ou non, et elle paraît
sur le profil du propriétaire. Le propriétaire seul modifie une liste, partagée ou non. Un membre mis sur une liste
n'en est jamais averti, et rien dans la bibliothèque n'est fait pour l'avertir.

Une fonctionnalité lit une liste de trois façons :

- **ses membres**, les sources d'un fil composé à partir d'eux (`members()`), avec le choix du propriétaire pour les
  réponses (à quiconque il suit, entre membres de la liste, ou aucune) et le fait que la liste soit **exclusive** : les
  membres d'une liste exclusive quittent le fil d'accueil du propriétaire et se lisent dans la liste
  (`exclusiveMembersOf()`) ;
- **les destinataires** qu'un propriétaire désigne par sa liste pour une invitation ou une conversation de groupe
  (`recipientsOf()`) ;
- **les listes où figure un membre**, les cases cochées à côté d'un nom (`listsContaining()`).

L'application décide qui peut être mis sur une liste par une seule interface, consultée avant chaque ajout : tout le
monde par défaut ; seulement les membres suivis, comme certains réseaux ; personne qui a bloqué le propriétaire. Un
refus ne donne aucune raison.

C'est une bibliothèque PHP sur `psr/clock`, `psr/event-dispatcher` et `symfony/uid`. Les listes vivent dans un magasin
derrière une seule interface : en mémoire pour les tests et les scripts, ou dans trois tables par Doctrine DBAL, où
deux requêtes simultanées ne dépassent jamais une borne. Elle ne garde aucun état entre deux appels et tourne dans un
worker. Les pages et les fils eux-mêmes reviennent à l'application ou à un bundle.

## État

| Partie | État |
|---|---|
| Listes d'un membre : titre, description, privée ou partagée, exclusive, réponses montrées ; cent par membre | Implémenté et testé |
| Membres mis sur une liste un à un ou cent à la fois, tous ou aucun, 5 000 par liste ; retirés | Implémenté et testé |
| Une liste privée cachée à tous sauf à son propriétaire, lue comme une liste qui n'existe pas | Implémenté et testé |
| Règle d'ajout consultée avant chaque ajout, refus sans raison | Implémenté et testé |
| Membres d'une liste, destinataires d'une invitation, listes où figure un membre, membres des listes exclusives | Implémenté et testé |
| Une liste lue strictement depuis un tableau, avec une cible de fuzz | Implémenté et testé |
| Événements aux seuls identifiants ; export des données d'un membre ; oubli d'un membre | Implémenté et testé |
| Magasin en mémoire | Implémenté et testé |
| Magasin Doctrine DBAL, son schéma, les bornes tenues sous des requêtes simultanées (SQLite, MySQL, PostgreSQL) | Implémenté et testé |
| Un bundle Symfony : pages, fil composé, effacement d'un compte | Pas écrit |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, l'installation, la construction du service. |
| [Listes](doc/fr/lists.md) | Ce que contient une liste, qui la voit, qui la modifie, ses bornes, et le format d'un formulaire ou d'une API. |
| [Intégrer une fonctionnalité](doc/fr/integrating.md) | Composer un fil, désigner des destinataires, cocher des cases, la règle d'ajout, exporter et oublier. |
| [Stockage](doc/fr/storage.md) | Les magasins en mémoire et sur Doctrine DBAL, leurs tables, et les bornes sous des requêtes simultanées. |
| [Points d'extension](doc/fr/extension-points.md) | Les ports, événements et arguments qu'une application choisit ou remplace. |
| [Tests](doc/fr/testing.md) | Les tests du paquet, sa cible de fuzz et son banc, et comment tester du code qui lit des listes. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/user-lists
```

```php
use Phil\UserLists\InMemoryUserListsStore;
use Phil\UserLists\ListDefinition;
use Phil\UserLists\UserLists;
use Symfony\Component\Clock\NativeClock;

$lists = new UserLists(new InMemoryUserListsStore(), new NativeClock());

$friday = $lists->create('member-7', ListDefinition::fromArray([
    'title' => 'Friday table',
    'visibility' => 'shared',
]));
$lists->addMany('member-7', $friday->id, ['member-12', 'member-31']);

$lists->members(null, $friday->id);              // ['member-12', 'member-31']: a shared list
$lists->recipientsOf('member-7', $friday->id);   // the same, for an invitation
$lists->listsContaining('member-7', 'member-12'); // [$friday]
```

## Prérequis

PHP 8.5 ou une version plus récente, avec `ext-mbstring` ; `doctrine/dbal` 4.6 ou plus récent pour le magasin en base.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
