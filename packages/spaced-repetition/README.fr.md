<!-- phil-dev source-sha256=1fc5ee1307297611ebfe61f41b06a899b1bc72fe1b20b10d22c36b3d2b4e661c -->
# phil/spaced-repetition

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/spaced-repetition/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/spaced-repetition)

**Planifiez des révisions pour que l'apprenant retienne plus en étudiant moins : l'algorithme FSRS-6, des étapes
d'apprentissage, une file de révision et des journaux de révision à rejouer.**

phil/spaced-repetition est une bibliothèque PHP simple, sans dépendances. Elle décide quand un apprenant doit revoir une
carte : juste avant qu'il l'oublie. Un cours, un paquet de vocabulaire, un ensemble de règles à apprendre ou les
questions d'un quiz deviennent des cartes ; l'apprenant répond Again, Hard, Good ou Easy ; le planificateur donne à la
carte sa prochaine date et le journal de la révision.

- **FSRS-6** : le Free Spaced Repetition Scheduler, à partir de ses formules publiées. Chaque carte a une stabilité — le
  nombre de jours après lesquels le rappel tombe à 90 % — et une difficulté de 1 à 10 ; chaque réponse déplace les deux.
  Les poids par défaut publiés servent un apprenant que personne n'a encore optimisé ; des poids entraînés sur les
  journaux de l'apprenant les remplacent, et les vecteurs FSRS-5 à dix-neuf poids sont lus aussi.
- **Une rétention visée** : l'apprenant, ou le cours, choisit la probabilité de rappel à laquelle une carte vient à
  échéance, de 70 % à 99 % ; une rétention plus basse donne des intervalles plus longs et moins de révisions.
- **Étapes d'apprentissage et de réapprentissage** : une carte nouvelle ou oubliée revient après de courtes attentes —
  une et dix minutes par défaut — avant d'obtenir un intervalle en jours.
- **Des boutons qui montrent leur attente** : `preview()` donne ce que chacune des quatre réponses ferait, pour afficher
  « 10 min », « 2 days », « 8 days » sur un écran de révision.
- **Une file pour une séance** : les cartes en apprentissage d'abord, puis les cartes échues dont l'oubli est le plus
  probable, puis les cartes nouvelles, chacune dans sa limite. Les jours manqués ne coûtent rien et aucune série n'est
  à perdre.
- **Des journaux à rejouer** : chaque révision donne un journal d'identifiants et de chiffres, jamais ce que la carte
  demande. Rejouer les journaux d'une carte sous de nouveaux poids donne à la carte ce que ces poids lui auraient
  donné.
- **Stable sur tous les serveurs** : les intervalles de trois jours ou plus sont dispersés pour que des cartes apprises
  ensemble ne viennent pas à échéance ensemble, à partir d'une empreinte de la carte et de son numéro de révision ; la
  même révision donne toujours la même date, et le planificateur ne garde aucun état, ce qui est sûr dans un *worker* de
  longue durée.
- **JSON versionné** : les cartes et les journaux s'encodent en petits objets JSON portant leur version et leur
  algorithme, et le décodage vérifie chaque champ, dans une limite de taille.

## État

| Partie | État |
|---|---|
| Les formules FSRS-6, avec lecture des poids FSRS-5 | Implémenté et testé |
| Les étapes d'apprentissage et de réapprentissage, les intervalles dispersés, les révisions du même jour | Implémenté et testé |
| L'aperçu, la probabilité de rappel, l'oubli d'une carte | Implémenté et testé |
| Le rejeu des journaux sous d'autres paramètres | Implémenté et testé |
| La file de révision | Implémenté et testé |
| Le codec JSON des cartes et des journaux | Implémenté et testé, soumis au fuzzing |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, l'installation, une première révision. |
| [L'algorithme](doc/fr/algorithm.md) | FSRS-6 : stabilité, difficulté, rappel, chaque formule et ses poids. |
| [Planification](doc/fr/scheduling.md) | Les états, les étapes, les intervalles, la dispersion, l'aperçu, la file et les rejeux. |
| [Stockage](doc/fr/storage.md) | Les colonnes d'une carte, le codec JSON, les journaux et les poids optimisés. |
| [Points d'extension](doc/fr/extension-points.md) | Les paramètres, la source de la dispersion, ce qui est stable. |
| [Tests](doc/fr/testing.md) | Les tests, la cible de fuzzing et le banc d'essai. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/spaced-repetition
```

```php
use Phil\SpacedRepetition\Card;
use Phil\SpacedRepetition\Rating;
use Phil\SpacedRepetition\Scheduler;

$scheduler = new Scheduler();
$now = new DateTimeImmutable();

$card = Card::new('deck-3/card-42', $now);
$outcome = $scheduler->review($card, Rating::Good, $now);

$outcome->card->due;          // ten minutes from now: the second learning step
$outcome->card->state;        // CardState::Learning
$outcome->log;                // the review, to keep for replays and optimisers

foreach ($scheduler->preview($outcome->card, $outcome->card->due) as $rating => $next) {
    echo $rating, ': ', $next->waitSeconds(), ' s', PHP_EOL;   // the wait each button would give
}
```

## Prérequis

PHP 8.5 ou une version plus récente.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
