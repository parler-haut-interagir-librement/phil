<!-- phil-dev source-sha256=0b0bc4ee6db2a488741ef28c2c505fb229a4a3c9934a1264afbd298ac4044c1b -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/form-logic` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.3-alpha.

Développement seulement.

### Modifié

- Les dépendances de développement acceptent `phil/forms-bundle` 0.6, la version mineure qu'ouvre sa branche principale,
  ainsi que 0.4 et 0.5.
- Les dépendances de développement exigent Symfony UX 3.9 (`symfony/stimulus-bundle`), pour son durcissement des
  requêtes auxquelles les composants répondent.
- Les dépendances de développement acceptent `phil/forms-bundle` 0.3, la version mineure de sa branche principale et
  aucune plus ancienne, pour que le paquet s'installe seul à côté de ce bundle.
- Les dépendances de développement demandent la dernière mineure de chaque dépendance (`twig/twig` 3.31,
  `symfony/stimulus-bundle` 3.8).
- Les dépendances de développement prennent `twig/twig` 3.31.1 ou plus récent, qui corrige les avis sur son bac à
  sable publiés le 2026-11-24.

## 0.1.2-alpha - 2026-11-20

L'archive qu'installe Composer contient de nouveau les tests.

### Modifié

- Les tests, parmi lesquels les cas de test de JsonLogic avec leur avis MIT, et les fichiers de développement sont dans
  l'archive qu'installe Composer, comme dans les autres paquets : `.gitattributes` a disparu.

## 0.1.1-alpha - 2026-11-18

### Modifié

- `phil/forms-bundle` 0.2 est accepté à côté de 0.1.

## 0.1.0-alpha - 2026-11-14

### Ajouté

- Les expressions, immuables et vérifiées à la construction : `Literal`, `ListOf`, `Variable`, `Missing`,
  `Comparison`, `Between`, `Not`, `AllOf`, `AnyOf`, `Conditional`, `In` et `Arithmetic`, chacune écrite comme une règle
  JsonLogic.
- `JsonLogicReader`, qui lit le sous-ensemble de JsonLogic — `var`, `missing`, `missing_some`, `==`, `!=`, `===`,
  `!==`, `<`, `<=`, `>`, `>=`, `!`, `!!`, `and`, `or`, `if`, `in`, `+`, `-`, `*`, `/`, `%`, `min`, `max` — en JSON ou
  décodé, refuse tout autre opérateur, et borne les octets, la profondeur, les nœuds, les listes et les textes d'une
  règle par ses `Limits`.
- `JsonLogicWriter`, qui écrit la règle canonique que relit le lecteur.
- `Evaluator`, avec les conversions de JsonLogic : l'égalité et l'ordre comme en JavaScript, les textes ordonnés par
  unités de code UTF-16, le texte lu comme un nombre en notation décimale seulement, les résultats non finis comme
  `null`, les nombres écrits comme les écrit JavaScript.
- `TypeChecker`, `Schema`, `VariableDefinition` et `VariableType` : une règle vérifiée selon les types des variables
  qu'elle lit, et `VariableNames`, les variables qu'elle lit.
- `FormLogic`, les conditions des champs et les variables calculées d'un formulaire dans l'ordre, chacune ne lisant que
  les étapes qui la précèdent, vérifiées selon les champs, écrites pour le stockage et pour le navigateur et relues.
- `Judge` et `Verdict` : le jugement par le serveur d'une réponse soumise, les champs masqués écartés en cascade, les
  variables calculées à stocker avec la réponse.
- Le contrôleur Stimulus `logic` et son évaluateur `logic.js` : les champs montrés et masqués, leurs contrôles
  désactivés, et les valeurs calculées montrées à mesure que le formulaire est rempli ; une règle illisible laisse
  chaque champ montré.
- `JsonLogicConditions`, le `ConditionEvaluator` de `phil/forms-bundle`, ses champs typés selon ce qu'ils prennent ; le
  contrôleur applique dans le navigateur les conditions des pages de ce bundle, à partir des étapes qu'écrit son
  `LogicSteps`, vérifiées selon le jugement propre au bundle.
- Les cas partagés de `tests/Fixtures/cases.json`, exécutés par PHPUnit et par Node ; les cas de test que publie
  JsonLogic, gardés avec leur avis MIT dans `tests/Fixtures/json-logic/`, exécutés par les deux, chaque refus et chaque
  différence sur les valeurs énumérés avec leur raison dans `differences.json` ; la suite navigateur du contrôleur dans
  une application avec AssetMapper et StimulusBundle, sous Panther ; la cible de fuzz du lecteur ; les bancs d'essai de
  la lecture, de l'évaluation et du jugement. `.gitattributes` laisse les tests hors de l'archive.
- La documentation dans `doc/`, un fichier par sujet, indexé par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
