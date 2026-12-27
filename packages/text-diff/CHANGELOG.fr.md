<!-- phil-dev source-sha256=46f337e677574b5bc08f24246530f2d60b6436e22c9929411d038cdaf56b2784 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/text-diff` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## 0.3.2-alpha - 2026-12-26

### Modifié

- Accepte `phil/ujo` 0.4, la version mineure qu'ouvre sa branche principale, ainsi que 0.3.
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

## 0.3.1-alpha - 2026-12-22

### Modifié

- Exige `phil/ujo` 0.3, la version mineure publiée le 2026-12-18, et aucune plus ancienne.

## 0.3.0-alpha - 2026-12-15

### Ajouté

- Une clé de comparaison pour `TextDiff::compare()` : une fermeture qui donne à chaque jeton la forme selon laquelle il
  est comparé, de sorte que deux graphies d'un même mot — deux éditions, une casse qui ne compte pas — soient
  conservées. Une `Operation` conservée porte les deux graphies, l'ancienne dans `tokens` et la nouvelle dans le
  nouveau `newTokens`, avec `newText()` ; `Diff::new()`, les positions des changements et le HTML de la différence
  suivent le nouveau texte.

### Modifié

- Accepte `phil/ujo` 0.2, la version mineure qu'ouvre sa branche principale, ainsi que 0.1.

## 0.2.0-alpha - 2026-12-08

### Ajouté

- `TextDiff::merge()`, la fusion à trois voies de deux modifications d'une même base, par mots par défaut ou par tout
  `Tokenizer` : une `Merge` de `MergeChunk` dans l'ordre de lecture, chaque `MergeChunkKind` inchangé, le nôtre, le
  leur, les deux — la même modification faite des deux côtés, prise une seule fois — ou en conflit, avec le texte de la
  base et des deux côtés. `Merge::isClean()`, `conflicts()`, `text()` — qui lance la nouvelle `UnresolvedConflict`
  tant qu'il reste un conflit — et `resolve()`, qui laisse l'appelant écrire chaque conflit : un côté, les deux, ou des
  marqueurs de conflit.
- La cible de fuzz `three-way-merge` : les morceaux redonnent les trois textes, et un côté laissé tel quel se fond dans
  l'autre.

### Modifié

- Comparer deux textes semblables ne coûte plus autant que leur longueur en travail sur des jetons isolés : le début
  et la fin communs, et chaque séquence de la différence, restent des séquences entières pendant que les opérations
  sont rassemblées. Deux textes identiques de 60 Ko sont comparés en 2,1 ms au lieu de 22,5 ms, un texte de 50 Ko avec
  quelques modifications en 29 ms au lieu de 36 ms ; les opérations données sont les mêmes.

## 0.1.1-alpha - 2026-11-17

Documentation seulement.

### Modifié

- La description de `composer.json`, affichée sur Packagist, dit ce que fait le paquet.
- Le README, en anglais et en français, dit ce que fait le paquet, sans la formulation de ses premières ébauches.
- `CONTRIBUTING.md` dit ce que fait le paquet et comment y travailler, sans la formulation de ses premières ébauches.

## 0.1.0-alpha - 2026-11-11

### Ajouté

- `Operation` et `OperationKind`, les séquences gardées, supprimées et insérées d'une différence.
- `Diff` : les opérations, les deux textes redonnés, `isIdentical()`, et `changes()`, la liste des `Change` —
  `ChangeKind` insertion, suppression ou remplacement — avec leurs positions en points de code.
- `Tokenizer` : des textes coupés en mots, en lignes, en paragraphes, ou en mots HTML avec les balises, les
  commentaires et les références de caractères entiers, une balise lue selon la grammaire de ses attributs pour qu'un
  `>` dans une valeur entre guillemets y reste ; des jetons qui redonnent le texte octet pour octet ; en mots et en
  HTML, chaque caractère des écritures han, hiragana, katakana, thaïe, lao, khmère et birmane est un jeton à lui seul,
  avec ses signes, pour que les textes écrits sans espaces soient comparés caractère par caractère.
- L'algorithme de différence O(ND) de Myers sur les jetons : le début et la fin communs mis de côté, la recherche
  bornée par un nombre de modifications au-delà duquel le milieu est remplacé en entier, les blancs entre deux
  modifications joints à elles, les suppressions avant les insertions dans chaque modification.
- `TextDiff`, la bibliothèque en un seul objet : `compare()`, `words()`, `lines()`, `paragraphs()`, `html()`,
  `documents()`, `toHtml()` et `documentToHtml()` ; son `Normalizer`, donné ou par défaut, pour les blocs d'une
  différence de documents.
- `HtmlFormatter` : une différence en HTML avec `<ins>` et `<del>`, le texte brut échappé, le HTML gardant la structure
  du nouveau texte, ses balises et ses références de caractères telles quelles et le texte entre elles échappé.
- Les documents UJO comparés bloc par bloc : les blocs appariés par identifiant à chaque niveau d'imbrication,
  `BlockChange` avec son `BlockChangeKind` — inchangé, modifié, ajouté, retiré, déplacé —, son parent et ses positions,
  et les `FieldChange` de son type, de ses données et de ses réglages par chemin, les textes comparés mot par mot ;
  `DocumentDiff` avec ses modifications et son premier niveau ; le HTML d'une différence de documents, chaque bloc
  normalisé, puis rendu par `phil/ujo` dans un `<div>` nommé d'après ce qui lui est arrivé.
- `TextDiffException`, implémentée par `InvalidText` et `InvalidConfiguration`.
- La documentation dans `doc/`, un fichier par sujet, indexé par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
