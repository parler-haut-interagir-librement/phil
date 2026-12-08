<!-- phil-dev source-sha256=48c231235ba3742584dd8dd7e202f470e2d38e821eb37d317fe08c4f7a50b335 -->
# Exceptions

Chaque exception implémente `Phil\TextDiff\Exception\TextDiffException`. Les deux levées sur un mauvais argument
étendent `InvalidArgumentException` ; celle levée sur une fusion lue trop tôt étend `LogicException`.

| Exception | Levée quand |
|---|---|
| `InvalidText` | un texte donné à `compare()`, `words()`, `lines()`, `paragraphs()`, `html()` ou `merge()` — ou un champ de texte d'un document — n'est pas de l'UTF-8 valide |
| `InvalidConfiguration` | `TextDiff` est construit avec une borne de modifications négative |
| `UnresolvedConflict` | `Merge::text()` est appelée alors que la fusion a un conflit ; `resolve()` les tranche à la place |

Les messages nomment ce qui ne va pas :

```
The text cannot be compared: it is not valid UTF-8.
The number of edits searched for cannot be negative; got -1.
The merge has 2 conflict(s): resolve them, or read its chunks.
```

`documentToHtml()` laisse passer `Phil\Ujo\Exception\UnknownBlockType` de `phil/ujo` quand le moteur de rendu n'a rien
pour le type d'un bloc. La comparaison de documents ne lève jamais d'exception à cause de leur structure : deux valeurs
`Document` quelconques peuvent être comparées.
