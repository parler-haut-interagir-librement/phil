<!-- phil-dev source-sha256=c2b5bdba1c89b07fbdc5e9e0fb72f4f8debacb7c1fee78dff15e071b4a91646e -->
# phil/story-graph

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/story-graph/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/story-graph)

**Écrivez des leçons à embranchements et des livres-jeux sous forme de graphes vérifiés : choix conditionnés par des
règles, variables, choix à usage unique et choix de repli, lectures à conserver, Twee 3.**

phil/story-graph est une bibliothèque PHP simple. Une histoire est un graphe de nœuds — des passages que l'on quitte
par leurs choix, et des fins — que le lecteur parcourt un choix à la fois. Une leçon à embranchements dans un cours,
un scénario qui évalue une décision, un livre-jeu : chacun est une histoire, et la bibliothèque garde l'endroit où
chaque lecteur en est, les choix qui lui sont ouverts, et si le graphe contient une impasse avant que quiconque le lise.

- **Des choix conditionnés par des règles** : un choix peut porter une condition, une règle de `phil/rules` évaluée sur
  la lecture — ses variables, le nombre de fois où chaque nœud a été visité — et sur des faits que l'application
  ajoute, comme le résultat d'un quiz. Un choix verrouillé est caché, ou affiché avec ce qu'il reste à faire.
- **Des variables et des effets** : une histoire déclare des variables entières, booléennes et textuelles ; un choix ou
  un nœud les fixe ou leur ajoute une valeur quand il est pris ou visité. Les entiers saturent à la borne d'un nombre
  JSON.
- **Des choix à usage unique et de repli** : un choix peut être pris une seule fois par lecture ; un choix de repli
  n'est ouvert que si aucun autre ne l'est, de sorte qu'un passage dont tous les choix sont verrouillés ou utilisés
  mène tout de même quelque part.
- **Des fins évaluées** : une fin peut nommer un résultat, comme `passed` ou `failed`, qu'un cours lit.
- **Un vérificateur avant la publication** : impasses, nœuds jamais atteints, pièges sans issue vers une fin, passages
  dont tous les choix peuvent être fermés, conditions qui lisent des variables non déclarées, et boucles, en temps
  linéaire dans la taille du graphe.
- **Des lectures comme valeurs** : une lecture est immuable et ne contient aucun identifiant de personne ; elle
  s'encode en JSON versionné pour être conservée entre deux requêtes, et une lecture commencée sur une révision
  antérieure de l'histoire est adoptée, non mal lue.
- **Des formats** : la forme JSON versionnée de l'histoire, sans perte et munie d'une empreinte ; Twee 3, la forme
  textuelle de Twine, lue et écrite pour le texte, les liens et les étiquettes ; JSON Canvas 1.0, pour voir la carte
  d'une histoire dans un éditeur de canevas.
- **Sûre sur des entrées non fiables** : chaque lecteur est strict et borné par `Limits`, aucune condition n'exécute de
  code, les macros des formats d'histoire sont gardées comme du texte et jamais exécutées, et les services ne gardent
  aucun état entre les appels.

## État

| Partie | État |
|---|---|
| Les histoires, les nœuds, les choix, les effets et leurs vérifications | Implémenté et testé |
| Le navigateur : démarrer, choix ouverts, choisir, adopter une lecture | Implémenté et testé |
| Le vérificateur de graphe | Implémenté et testé |
| La forme JSON des histoires et des lectures | Implémenté, testé et soumis au fuzzing |
| Twee 3, lu et écrit | Implémenté, testé et soumis au fuzzing |
| La carte JSON Canvas | Implémenté et testé |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, l'installation, une première histoire. |
| [Histoires et lectures](doc/fr/stories.md) | Nœuds, choix, conditions, variables, effets, navigateur et révisions. |
| [Vérifier une histoire](doc/fr/checking.md) | Ce que le vérificateur de graphe trouve, et la gravité de chaque constat. |
| [Formats](doc/fr/formats.md) | La forme JSON, les lectures conservées, Twee 3 et JSON Canvas. |
| [Points d'extension](doc/fr/extension-points.md) | Types de conditions, faits de l'application, limites, ce qui est stable. |
| [Tests](doc/fr/testing.md) | Les tests, les cibles de fuzzing et le banc d'essai. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/story-graph
```

```php
use Phil\Rules\Fact\Facts;
use Phil\Rules\Type\ConditionTypes;
use Phil\StoryGraph\Json\ReadingCodec;
use Phil\StoryGraph\Json\StoryReader;
use Phil\StoryGraph\Navigator;

$story = new StoryReader(ConditionTypes::builtIn())->fromJson($storedStory);
$navigator = new Navigator();
$codec = new ReadingCodec();

$reading = $navigator->start($story);
$facts = Facts::of(['quiz.score' => $score]);    // what the application knows besides the reading

foreach ($navigator->choices($story, $reading, $facts) as $option) {
    // $option->choice->label, $option->open; a locked choice: $option->result->explanation()
}

$reading = $navigator->choose($story, $reading, 'read', $facts);
$navigator->current($story, $reading)->body;   // the author's text, escaped by the page that shows it
$stored = $codec->encode($reading);            // kept beside the learner's identifier
```

## Prérequis

PHP 8.5 ou une version plus récente, et `phil/rules`.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
