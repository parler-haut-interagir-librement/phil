<!-- phil-dev source-sha256=7afe14c3d8655267febc96f86e7248189d9df87af6deb748c7539dc389169804 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/suggested-edits` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## 0.1.1-alpha - 2026-12-16

### Modifié

- Exige `phil/text-diff` 0.3, la version mineure publiée le 2026-12-15, et aucune plus ancienne.

## 0.1.0-alpha - 2026-12-08

### Ajouté

- `SuggestedEdits` : `submit()` avec un résumé obligatoire et aucune politique par défaut, `review()` contre le texte
  actuel, `accept()` en entier ou changement par changement, `reject()` avec une raison, `withdraw()` par l'auteur seul,
  `queueOf()` lue par pages de 200 et filtrée par la politique, jamais les suggestions du membre lui-même, et
  `erase()` ; un membre ne relit jamais sa propre suggestion, et les refus viennent dans un ordre fixe : l'auteur, une
  suggestion déjà décidée, la politique.
- `Merger` et `Review` : la fusion à trois, jeton par jeton, de la base avec le texte proposé et le texte actuel ; un
  changement s'applique s'il ne partage aucun jeton avec un changement du contenu et ne touche aucune insertion, bord
  compris ; sa place dans le texte actuel en caractères et en octets ; la seconde comparaison épargnée quand le contenu
  n'a pas changé.
- `Suggestion`, `SuggestionStatus`, `Target` (un sujet et un bloc UJO facultatif), `SuggestedChange`, `Acceptance` avec
  le coauteur à créditer, `Limits` (textes de 64 Kio, 20 en attente par cible, 50 par membre, 1 000 modifications par
  comparaison) et `Identifier` ; identifiants ULID.
- `Contract\SuggestionPolicyInterface`, `Contract\SuggestionStoreInterface` et `InMemorySuggestionStore` ; le
  `decide()` du magasin n'écrit une décision que tant que la suggestion attend, pour que d'une acceptation et d'un refus
  pris en même temps, ou de deux acceptations, la seconde soit refusée avant son événement et que son texte ne soit
  jamais fusionné.
- `Event\SuggestionSubmitted`, `SuggestionAccepted`, `SuggestionRejected` et `SuggestionWithdrawn`, aux identifiants
  seuls.
- `Exception\SuggestedEditsExceptionInterface`, `InvalidSuggestion`, `SuggestionRefused`, `LimitReached`,
  `ChangeNotApplicable` et `UnknownSuggestion`.
- La cible de fuzz `merge` et le banc `SuggestedEditsBench`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
