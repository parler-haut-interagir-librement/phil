<!-- phil-dev source-sha256=f8b4fce233ad0d7a80837157c0516979e473f4c15c4281e54495e3c00a703274 -->
# phil/press-accreditation

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/press-accreditation/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/press-accreditation)

**Accréditer les médias à un événement : demandes avec des liens vers des travaux publiés, décisions avec leur motif
et leur piste d'audit, un recours devant un autre réviseur, une vue réduite pour les badges et l'entrée, les retombées
gardées, et chaque demande purgée après l'événement.**

phil/press-accreditation est une bibliothèque PHP.

Un festival, un congrès, un lancement : des journalistes, des photographes et des créateurs demandent à le couvrir,
un réviseur les accrédite ou refuse avec un motif, l'entrée vérifie leur badge, et après l'événement l'organisateur
rassemble ce qui a été publié. La bibliothèque tient le bureau de presse d'un événement — ce qu'il accrédite, chaque
demande et chaque étape depuis, les badges remis, les retombées — et donne à chaque lecteur ce sur quoi il agit.

Une demande nomme la personne par l'identifiant opaque de l'application et par le nom de son badge, son média, son
rôle, où paraîtra la couverture, et des liens vers ses travaux publiés. Le réviseur les lit, puis approuve ou refuse
avec un motif d'une liste fermée ; les liens sont retirés à la décision, et l'étape garde qui a décidé, quand et
pourquoi. Un refus ou un retrait se conteste une fois, avec les liens de nouveau, et se décide par un autre réviseur.
Chaque rôle peut avoir ses places, comme la fosse des photographes.

Le bureau ne demande que ce dont l'accréditation a besoin : des liens vers des travaux déjà publics, jamais une pièce
d'identité, aucun texte libre. L'entrée lit les badges — numéro, nom, média, rôle — et rien de plus. Quelques jours
après l'événement, le bureau retire chaque demande et garde les retombées, qui ne nomment que des médias.

La bibliothèque ne garde aucun état et ne lit aucune horloge : l'application range le bureau, en JSON, et lui donne
chaque moment.

## Statut

| Partie | État |
|---|---|
| `PressDesk` : politique, demandes, badges et retombées, toujours valides ; ses décisions | Implémenté |
| `AccreditationRequest` et `Step` : une demande et sa piste d'audit, chaque étape suivant la précédente | Implémenté |
| `AccreditationPolicy` : les rôles accrédités, les preuves demandées, le dernier jour, les places de chaque rôle | Implémenté |
| `Role`, `Medium`, `Status` et `Reason` : des listes fermées, écrites par leurs valeurs | Implémenté |
| La file de révision, les badges et la liste de l'entrée, les comptes par statut | Implémenté |
| Le recours, une fois, décidé par un autre réviseur ; le badge rendu après un retrait contesté | Implémenté |
| Les retombées publiées après l'événement, gardées sous le média | Implémenté |
| La purge après l'événement, l'export et l'effacement d'une demande | Implémenté |
| `PressDeskJson` : la forme rangée d'un bureau, stricte, chaque erreur avec sa place | Implémenté |
| Un bundle Symfony : rangement, formulaires, badges imprimés, trousse de presse, purge selon un horaire | Pas dans ce paquet |

## Documentation

| Document | Ce qu'il couvre |
|---|---|
| [Installation](doc/fr/installation.md) | Prérequis et installation. |
| [Utilisation](doc/fr/usage.md) | Demandes, décisions, recours, places, badges, retombées et rangement. |
| [Vie privée](doc/fr/privacy.md) | Ce qui est demandé, qui lit quoi, la purge après l'événement, l'export et l'effacement. |
| [Points d'extension](doc/fr/extension-points.md) | Ce qu'une application peut remplacer ou ajouter, et quand c'est stable. |
| [Tests](doc/fr/testing.md) | Les tests du paquet et sa cible de fuzzing. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/press-accreditation
```

```php
use Phil\PressAccreditation\{AccreditationPolicy, Medium, PressDesk, Reason, Role};

$desk = PressDesk::of('summer-fest', new DateTimeImmutable('2027-06-13'), new AccreditationPolicy(capacity: ['photographer' => 12]))
    ->submit('u-104', 'Ana Silva', 'Le Devoir', Role::Photographer, [Medium::Online, Medium::Print], ['https://www.ledevoir.com/culture/123'], new DateTimeImmutable('2027-05-01T10:00:00-04:00'))
    ->approve('u-104', 'staff-7', new DateTimeImmutable('2027-05-02T09:30:00-04:00'));

$desk->badges();             // #1, Ana Silva, Le Devoir, photographer: no proof, no history
$desk->hasAccess('u-104');   // true: open the press kit
$desk->withCoverage('u-104', 'https://www.ledevoir.com/culture/456', Medium::Online);
```

## Prérequis

PHP 8.5 ou une version plus récente, avec l'extension mbstring, et phil/url.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
