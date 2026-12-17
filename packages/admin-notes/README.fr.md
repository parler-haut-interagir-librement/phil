<!-- phil-dev source-sha256=7fe1584432cf2d10046d1549ac64fe3cb3a6c07e60999f6d9dffb184e16fc8cf -->
# phil/admin-notes

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/admin-notes/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/admin-notes)

**Des notes internes sur toute fiche d'une application — un membre, une commande, un groupe, une demande — tenues à
l'écart de ce que la personne voit : « appelé le 3, remboursement promis », « ne plus rembourser », « demande qu'on ne
l'appelle pas ».**

phil/admin-notes attache des **notes** à toute fiche que l'application nomme par un type et un identifiant. Une note
est du texte brut d'au plus 5 000 caractères, sauts de ligne gardés, jamais du Markdown ni du HTML. Elle est de l'une
de deux sortes :

- une **note du personnel**, lue par le personnel que la politique d'accès de l'application laisse lire les notes de
  cette fiche ;
- une **note personnelle**, lue par son auteur seul : l'aide-mémoire d'un modérateur, ou la note privée d'un membre sur
  le profil d'un autre.

L'auteur modifie sa note. Le personnel qui peut écrire **épingle** jusqu'à trois notes en tête d'une fiche, où elles se
montrent en premier à chaque ouverture ; un gestionnaire supprime toute note du personnel. Une fiche tient jusqu'à cinq
cents notes du personnel, et chaque membre jusqu'à cinq cents notes personnelles sur elle.

- Une note que le membre ne peut pas lire se lit comme aucune note : son existence n'est jamais dite.
- Chaque note écrite, modifiée, épinglée, désépinglée ou supprimée, et chaque lecture des notes du personnel d'une
  fiche, est diffusée avec des identifiants seulement, pour un journal d'audit et le registre de qui a consulté les
  notes sur une personne.
- Une durée de conservation supprime les notes modifiées pour la dernière fois depuis plus longtemps qu'un site les
  garde.
- Ce qu'un membre a écrit, et les notes du personnel sur la fiche qui le représente, sortent dans l'export de ses
  données, sans le nom du personnel ; ses notes personnelles partent avec son compte, et son nom quitte ses notes du
  personnel.

C'est une librairie PHP pure sur `psr/clock`, `psr/event-dispatcher` et `symfony/uid`. Les notes vivent dans un
magasin derrière une interface, en mémoire pour les tests et les scripts. Elle ne garde aucun état entre deux appels et
tourne en worker. Les pages, la table de la base, l'action EasyAdmin et les mentions de collègues appartiennent à
l'application ou à un bundle.

## État

| Partie | État |
|---|---|
| Notes du personnel et notes personnelles sur toute fiche, texte brut d'au plus 5 000 caractères | Implémenté et testé |
| Accès par la politique de l'application : lire, écrire, gérer ; `StaffListPolicy` pour les petits sites | Implémenté et testé |
| L'auteur modifie ; l'auteur ou un gestionnaire supprime ; cinq cents notes par fiche et par portée | Implémenté et testé |
| Jusqu'à trois notes épinglées par fiche, montrées en premier | Implémenté et testé |
| Pages de notes, épinglées d'abord, puis les plus récentes ; un compte pour un badge | Implémenté et testé |
| Événements avec des identifiants seulement, lectures des notes du personnel comprises | Implémenté et testé |
| Conservation, export des données d'un membre, oubli d'un membre ou d'une fiche | Implémenté et testé |
| Un brouillon lu strictement depuis un tableau, avec une cible de fuzz | Implémenté et testé |
| Magasin en mémoire | Implémenté et testé |
| Un bundle Symfony : magasin Doctrine, voteur, action et champ « Notes » d'EasyAdmin, mentions | Pas écrit |

## Documentation

| Document | Ce qu'il couvre |
|---|---|
| [Installation](doc/fr/installation.md) | Prérequis, installation, construction du service. |
| [Notes](doc/fr/notes.md) | Ce qu'une note contient, qui la lit et la modifie, ses bornes, et le format que donne un formulaire ou une API. |
| [Intégrer une fonctionnalité](doc/fr/integrating.md) | La page d'une fiche, la politique d'accès, le journal d'audit, la conservation, les données d'un membre et l'effacement. |
| [Points d'extension](doc/fr/extension-points.md) | Les ports et les événements qu'une application choisit ou remplace. |
| [Tests](doc/fr/testing.md) | Les tests du paquet, sa cible de fuzz et son banc, et comment tester du code qui lit des notes. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/admin-notes
```

```php
use Phil\AdminNotes\AdminNotes;
use Phil\AdminNotes\InMemoryAdminNotesStore;
use Phil\AdminNotes\NoteDraft;
use Phil\AdminNotes\RecordRef;
use Phil\AdminNotes\StaffListPolicy;
use Symfony\Component\Clock\NativeClock;

$notes = new AdminNotes(new InMemoryAdminNotesStore(), new StaffListPolicy(['ada', 'bob']), new NativeClock());

$member = new RecordRef('member', '42');
$warning = $notes->add('ada', $member, new NoteDraft('Do not refund again: refunded twice in 2026.'));
$notes->pin('ada', $warning->id);
$notes->add('bob', $member, new NoteDraft("Called on the 3rd.\nWill call back Monday."));

$notes->notesOn('bob', $member);   // the pinned warning, then the call
$notes->count('carol', $member);   // 0: carol is not staff
```

## Prérequis

PHP 8.5 ou une version plus récente avec `ext-mbstring`.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
