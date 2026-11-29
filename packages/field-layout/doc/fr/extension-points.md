<!-- phil-dev source-sha256=f9e15a1b73c939a5bcf4841792438f3520e3c17418d9e801055ffbe73fd0fcb0 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Garder des mises en page en YAML, en JSON ou dans une colonne de réglages | Analysez-les en tableaux et appelez `ArrayLayoutReader::read()` ; stockez `FieldLayout::toArray()` |
| Déclarer une mise en page à côté d'une classe de formulaire | Mettez `#[LayoutTab]` sur la classe et `#[Place]` sur ses propriétés, et appelez `AttributeLayoutReader::read()` |
| Réutiliser un groupe d'emplacements | Déclarez un ensemble de champs sous `sets` et importez-le sous un préfixe, ou appelez `FieldSet::import()` |
| Dépendre de qui édite ou de l'état de l'enregistrement | Déclarez des variables de contexte et donnez leurs valeurs à `LayoutJudge::judge()` |
| Vérifier les règles par rapport aux types des champs | Construisez un `Schema` de `phil/form-logic` et appelez `FieldLayout::check()` |
| Afficher, masquer et verrouiller des champs dans le navigateur | Donnez `FieldLayout::visibility()` au contrôleur Stimulus de `phil/form-logic`, et rejouez `editability()` |
| Produire le rendu du formulaire | Construisez les enfants du formulaire à partir de `FieldLayout::placements()` et disposez-les par `Tab::rows()` |
| Lire des règles avec d'autres limites | Passez un `JsonLogicReader` de `phil/form-logic` à `ArrayLayoutReader` |

## Ce qui est stable

- Les clés de la définition lue par `ArrayLayoutReader` et écrite par `FieldLayout::toArray()`.
- Les valeurs de `Width` et de `PlacementState`, aptes à des colonnes de base de données.
- L'ordre dans lequel `LayoutJudge` décide et ce qu'il écrit : le changer changerait ce qu'une soumission stocke, si bien
  que cela ne change qu'avec une version mineure, dite dans le CHANGELOG.

## Exceptions

Toute exception implémente `Exception\FieldLayoutExceptionInterface`. `Exception\InvalidLayout` est une mise en page que
le paquet refuse de construire — un nom mal formé, une poignée placée deux fois, une règle qui lit une poignée
ultérieure, une clé qu'il ne connaît pas, une règle qui ne convient pas aux types ; sa propriété `handle` nomme
l'emplacement, quand il y en a un.
