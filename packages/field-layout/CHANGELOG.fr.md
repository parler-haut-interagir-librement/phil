<!-- phil-dev source-sha256=0b9953169febab2fcb1e0ffb619c2f924fd0c0e5f7469e37b5b588df9b543700 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/field-layout` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## 0.1.0-alpha - 2026-11-29

### Ajouté

- `FieldLayout`, `Tab` et `Placement` : la mise en page déclarée d'un formulaire d'édition — des onglets, des
  emplacements avec une poignée, une largeur en quarts (`Width`), un libellé, des instructions, un conseil et un
  avertissement propres, un champ placé deux fois sous deux poignées —, bornée à 50 onglets, 50 variables de contexte et
  500 emplacements ; `Tab::rows()` met les emplacements en rangées de quatre quarts.
- Des conditions pour afficher et pour modifier un emplacement, règles du sous-ensemble JsonLogic de `phil/form-logic`,
  qui lisent seulement les poignées placées avant elles et les variables de contexte déclarées ;
  `FieldLayout::visibility()` et `editability()` les donnent au navigateur, et `FieldLayout::check()` les vérifie par
  rapport aux types des champs.
- `FieldSet` : des emplacements importés sous un préfixe, leurs poignées et les poignées que lisent leurs conditions
  renommées.
- `ArrayLayoutReader` : la mise en page lue à partir de sa définition en tableaux, comme la donne un fichier YAML ou
  JSON, avec refus de toute clé inconnue ; `FieldLayout::toArray()` la réécrit.
- `AttributeLayoutReader`, avec `#[LayoutTab]` et `#[Place]` : la mise en page déclarée sur une classe et ses
  propriétés.
- `LayoutJudge`, `Decision` et `PlacementState` : la décision du serveur sur une soumission — un emplacement masqué ni
  validé ni écrit sauf s'il est toujours sauvegardé, un emplacement en lecture seule qui garde sa valeur enregistrée,
  rien d'écrit qui ne soit validé.
- `InvalidLayout`, sous `FieldLayoutExceptionInterface`, qui nomme l'emplacement concerné.
- La cible de fuzzing du lecteur de définitions, et le banc d'essai de la lecture et du jugement de cinq cents
  emplacements.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
