<!-- phil-dev source-sha256=8f952b18a718d52ad11ba8cf278bbc14be3c10d6b5a202012c705e4fdce9a3ca -->
# Fusionner trois textes

Deux personnes modifient le même texte à partir de la même version : `TextDiff::merge()` prend cette version, la base,
et les deux modifications, et retourne un `Merge`. Ce qu'un seul côté a changé est pris ; le même changement fait des
deux côtés est pris une fois ; un passage de la base que chaque côté a changé autrement est un conflit, gardé avec la
base et les deux propositions pour que l'appelant tranche.

```php
use Phil\TextDiff\MergeChunk;
use Phil\TextDiff\TextDiff;

$differ = new TextDiff();
$merge = $differ->merge('The quick brown fox.', 'The slow brown fox.', 'The quick brown dog.');

$merge->isClean(); // true
$merge->text();    // 'The slow brown dog.'

$merge = $differ->merge('The quick brown fox.', 'The slow brown dog.', 'The quick red cat.');

$merge->isClean();                 // false
$merge->conflicts()[0]->base;      // 'fox'
$merge->conflicts()[0]->ours;      // 'dog'
$merge->conflicts()[0]->theirs;    // 'cat'
$merge->resolve(static fn (MergeChunk $conflict): string => '['.$conflict->ours.'|'.$conflict->theirs.']');
// 'The slow red [dog|cat].'
```

## Granularité

Le quatrième argument est un `Tokenizer`, les mots par défaut. Les mots conviennent à deux personnes qui modifient le
même paragraphe : chacune garde le changement de l'autre à un mot voisin. Les lignes fusionnent comme `diff3` et
`git merge-file`, un conflit étant une suite de lignes. Les paragraphes et le HTML fonctionnent de la même façon ; en
HTML, une balise est un jeton et n'est jamais coupée.

## Morceaux

`Merge::$chunks` liste les passages dans l'ordre de lecture. Chaque `MergeChunk` porte le texte de la base et de chaque
côté pour ce passage, et son `MergeChunkKind` :

| Genre | Le passage | `merged()` |
|---|---|---|
| `Unchanged` | gardé par les deux côtés | la base |
| `Ours` | changé par le premier côté seulement | le premier côté |
| `Theirs` | changé par le second côté seulement | le second côté |
| `Both` | changé de la même façon par les deux côtés | ce changement |
| `Conflict` | changé autrement par chaque côté, ou inséré autrement au même endroit | `null` |

Mis bout à bout, les morceaux redonnent chacun des trois textes : le `base` de chaque morceau donne la base, le `ours`
le premier côté, le `theirs` le second côté.

## Lire le résultat

- `isClean()` dit s'il n'y a aucun conflit ; `conflicts()` liste les morceaux en conflit.
- `text()` donne le texte fusionné, et lève `UnresolvedConflict` quand il reste un conflit.
- `resolve($resolver)` donne le texte fusionné, chaque conflit remplacé par ce que l'appelable écrit pour lui : un
  côté, les deux, ou des marqueurs de conflit en lignes.

```php
$text = $merge->resolve(static fn (MergeChunk $conflict): string => "<<<<<<< ours\n".$conflict->ours
    ."=======\n".$conflict->theirs.">>>>>>> theirs\n");
```

## Fonctionnement

Chaque côté est comparé à la base par le même algorithme de Myers que `compare()`, et les jetons que chaque comparaison
garde sont appariés à leur place dans le côté. La fusion parcourt ensuite la base : les jetons que les deux côtés
gardent, à l'endroit où le parcours est rendu dans chacun, forment un morceau inchangé ; ce qui se trouve entre deux
d'entre eux est tranché selon le côté qui l'a changé. C'est le diff3 de Khanna, Kunal et Pierce, « A Formal
Investigation of Diff3 » (2007).

La borne de modifications s'applique à chaque comparaison : au-delà, un côté est vu comme remplaçant d'un bloc le
milieu de la base, et la fusion a des conflits plus larges, jamais un texte faux.
