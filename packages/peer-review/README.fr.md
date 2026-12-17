<!-- phil-dev source-sha256=4f2ed18a9cbfe42c9817a013ed8895cf3240ae33febd5f53c0393b2088121df0 -->
# phil/peer-review

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/peer-review/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/peer-review)

**Évaluation équitable par les pairs pour des cours : des phases datées, une répartition équilibrée tirée d'un germe,
un étalonnage sur des exemples déjà notés, et une double note pour le travail et pour les corrections.**

phil/peer-review est une bibliothèque PHP simple. Un enseignant définit une activité — ses phases datées, une grille
et une politique — ; les participants remettent un travail, évaluent les travaux de leurs pairs, et reçoivent une note
pour leur travail et une autre pour la qualité de leurs corrections. La bibliothèque garde ce que font les
participants par un seul port et ne décide rien qu'elle ne puisse expliquer.

- **Des phases datées, lues sur l'horloge** : la remise, un étalonnage facultatif, la correction et la notation se
  suivent sans interruption ; chaque action s'ouvre et se ferme avec sa phase, qu'une tâche planifiée s'exécute ou non.
- **Une répartition équilibrée que chacun peut vérifier** : chaque travail reçoit autant de correcteurs que la
  politique en demande et chaque auteur corrige autant de travaux, jamais le sien ni celui d'un auteur avec qui il est
  en conflit ; le tirage vient d'un germe, si bien que publier le germe prouve qu'il n'a pas été arrangé. Un travail
  peut aussi être attribué à la main.
- **Un étalonnage avant de juger les autres** : les correcteurs évaluent des exemples déjà notés jusqu'à ce que leurs
  scores se rapprochent de la référence des enseignants, dans la tolérance, ou jusqu'à ce que leurs tentatives
  s'épuisent ; personne n'est bloqué, et les notes disent qui était d'accord.
- **Une seule grille partout** : les pairs, les auteurs sur leur propre travail, les enseignants et les exemples
  remplissent les mêmes critères pondérés, chacun sur sa propre échelle.
- **Une double note avec son explication** : la note du travail est l'évaluation des enseignants quand elle l'emporte,
  sinon la médiane ou la moyenne des pairs ; la qualité d'une correction est son écart à une référence — celle des
  enseignants, ou celle des autres pairs, critère par critère — et une correction sans assez de comparaisons n'est pas
  notée plutôt que notée sur trop peu.
- **Anonyme par défaut, identifiants seulement** : les auteurs lisent leurs commentaires dès la phase de notation,
  sans le nom de leurs pairs sauf si l'activité les révèle ; les participants sont des identifiants opaques et stables,
  jamais des adresses courriel, et les événements ne portent que des identifiants.

## État

| Partie | État |
|---|---|
| Activités : calendrier, grille, politique | Implémenté et testé |
| Remise, répartition aléatoire et manuelle avec conflits | Implémenté et testé |
| Étalonnage sur des exemples déjà notés | Implémenté et testé |
| Évaluations par les pairs, par soi-même et par les enseignants, commentaires | Implémenté et testé |
| La double note et son explication | Implémenté et testé |
| Le port de stockage et son stockage en mémoire | Implémenté et testé |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, l'installation, une première activité. |
| [Activités](doc/fr/activities.md) | Phases, grille, politique, remise, répartition, étalonnage, évaluation, commentaires. |
| [Notation](doc/fr/grading.md) | La note d'un travail, la qualité d'une correction, la note finale. |
| [Points d'extension](doc/fr/extension-points.md) | Le stockage, les événements, l'horloge, ce qui est stable. |
| [Tests](doc/fr/testing.md) | Les tests et le banc d'essai. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/peer-review
```

```php
use Phil\PeerReview\Activity;
use Phil\PeerReview\PeerReview;
use Phil\PeerReview\Phase;
use Phil\PeerReview\PhaseWindow;
use Phil\PeerReview\Schedule;
use Phil\ProposalReview\Criterion;
use Phil\ProposalReview\Score;

$activity = new Activity('essay-1', new Schedule([
    new PhaseWindow(Phase::Submission, new DateTimeImmutable('2027-02-01'), new DateTimeImmutable('2027-02-08')),
    new PhaseWindow(Phase::Assessment, new DateTimeImmutable('2027-02-08'), new DateTimeImmutable('2027-02-15')),
    new PhaseWindow(Phase::Grading, new DateTimeImmutable('2027-02-15'), new DateTimeImmutable('2027-02-22')),
]), [new Criterion('argument', weight: 2, max: 10), new Criterion('style', max: 5)]);

$peerReview = new PeerReview($store, $clock, $dispatcher);

$peerReview->submit($activity, 'work-17', 'student-17', 'files/essay-17.pdf');   // during submission
$peerReview->allocate($activity, $seed);                                          // once submission is over
$peerReview->assess($activity, 'work-17', 'student-4', [new Score('argument', 7), new Score('style', 4)], 'Clear.');

$grades = $peerReview->grades($activity);
$grades->participant('student-17')?->final;                                        // 0 to 1, or null
```

## Prérequis

PHP 8.5 ou une version plus récente, `phil/proposal-review` (critères, scores et leur arithmétique), `psr/clock` et
`psr/event-dispatcher`.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
