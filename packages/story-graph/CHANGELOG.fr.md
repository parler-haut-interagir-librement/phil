<!-- phil-dev source-sha256=8b75ed783270a2c4ec33c54dfaa3d01c714b7cc8c645728bc78261ea3f3490c1 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/story-graph` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## 0.1.0-alpha - 2026-11-28

### Ajouté

- `Story`, `Node`, `NodeKind`, `Choice`, `WhenLocked`, `Effect` et `EffectKind` : une histoire à embranchements
  vérifiée dans son ensemble — nœuds uniques, départ et cibles présents, effets sur des variables déclarées de leur
  genre — dans ses `Limits`.
- `Navigator` : une lecture démarrée, les choix qu'elle voit — les choix verrouillés cachés ou affichés avec leur
  explication, ceux à usage unique écartés une fois utilisés, les choix de repli ouverts seulement quand aucun autre
  ne l'est —, un choix pris avec ses effets et ceux de sa cible, et une lecture d'une révision antérieure adoptée.
- `Reading`, `Step` et `ChoiceOption`, et `ReadingFacts` : les faits `var.<name>`, `visits.<node>`, `story.node` et
  `story.turns`, puis ceux de l'application.
- `Check\GraphChecker`, `Check\Report`, `Check\Finding`, `Check\FindingKind` et `Check\Severity` : impasses, variables
  et nœuds inconnus dans les conditions, nœuds inatteignables, pièges, blocages, fin manquante et boucles, en temps
  linéaire.
- `Json\StoryReader` et `Json\StoryWriter` : la forme JSON versionnée d'une histoire, stricte, bornée et munie d'une
  empreinte, ses conditions sous la forme de `phil/rules`.
- `Json\ReadingCodec` : les lectures en JSON versionné, chaque membre vérifié.
- `Twee\TweeReader`, `Twee\TweeImport` et `Twee\TweeWriter` : Twee 3 lu, avec les notes de ce qui est laissé de côté,
  et écrit de sorte qu'il se relise en lui-même.
- `Canvas\CanvasExporter` : la carte d'une histoire comme document JSON Canvas 1.0.
- Les exceptions `StoryGraphException`, `InvalidStory`, `InvalidReading`, `ChoiceUnavailable`, `InvalidTwee`,
  `LimitExceeded` et `InvalidLimit`.
- Les cibles de fuzzing des lecteurs JSON et du lecteur Twee, et le banc d'essai des choix, du vérificateur et des
  lecteurs.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
