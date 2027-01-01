<!-- phil-dev source-sha256=a0b34ead83dccfe7ecbe570b84411202ca4a59e58d9d14a166fe202835409445 -->
# Formules

Un champ à formule calcule sa valeur à partir d'autres champs du même enregistrement et d'agrégats d'enregistrements
liés. La formule est analysée à la construction de son champ, vérifiée à celle de son ensemble de champs, et calculée
par le validateur, une fois toutes les valeurs saisies acceptées.

```php
new Field('total', FieldType::Formula, 'Total', formula: 'price * quantity * (1 - discount / 100)', scale: 2)
```

## Le langage

| Élément | Formes |
|---|---|
| Nombres | `42`, `3.25` ; 32 caractères au plus |
| Constantes | `true`, `false`, `null` |
| Champs | une clé du même ensemble de champs : `price` |
| Arithmétique | `+`, `-`, `*`, `/`, `%`, `-` unaire, parenthèses |
| Comparaisons | `==`, `!=`, `<`, `<=`, `>`, `>=` ; elles ne s'enchaînent pas |
| Logique | `and`, `or`, `not` |
| Fonctions | `if(condition, then, else)`, `min(…)`, `max(…)` (de 1 à 16 valeurs), `abs(x)`, `floor(x)`, `ceil(x)`, `round(x)`, `round(x, decimals)`, `coalesce(…)` (la première valeur qui n'est pas `null`) |
| Agrégats | `sum(relation.field)`, `avg(relation.field)`, `min(relation.field)`, `max(relation.field)`, `count(relation)` |

Précédence, de la plus faible : `or`, `and`, `not`, les comparaisons, `+` et `-`, puis `*`, `/` et `%`, puis le `-`
unaire. Les noms de fonctions sont en minuscules ; un nom suivi de `(` est une fonction, tout autre nom est un champ.

## Valeurs

Une formule lit des entiers, des décimaux (comme flottants), des booléens et d'autres formules ; un champ de texte, de
date ou à choix ne peut pas être lu, et la construction de l'ensemble de champs le dit. Le résultat est arrondi à
l'échelle (`scale`) du champ ; avec une échelle de 0, c'est un entier.

Rien ne lève d'exception pendant le calcul. Une valeur d'un mauvais genre, une valeur manquante, une division par zéro
ou un résultat trop grand pour être fini donne `null`, et `null` se propage dans l'arithmétique et les comparaisons :

- `if` prend sa branche `then` seulement sur `true` ; `null` et `false` prennent `else`, et la branche non prise n'est
  pas calculée ;
- `and` vaut `false` dès qu'un côté vaut `false`, `or` vaut `true` dès qu'un côté vaut `true`, sinon `null`
  l'emporte ;
- `==` et `!=` comparent deux nombres ou deux booléens ; `<`, `<=`, `>`, `>=` comparent deux nombres ; tout le reste
  donne `null` ;
- `min` et `max` ignorent les valeurs `null` et donnent `null` quand un booléen s'y trouve ou qu'aucun nombre ne
  reste ;
- `round(x, n)` accepte `n` de 0 à 10.

**Montants d'argent.** Les formules calculent en nombres flottants binaires : un résultat qui tombe sur un demi-cent
peut être arrondi au cent inférieur, `7.5 * 83.71` donnant `627.82` au lieu de `627.83`. Tant que les formules ne
calculent pas en décimaux exacts, ne facturez pas à partir de l'une d'elles : calculez le montant en cents entiers dans
l'application.

## Enregistrements liés

Un ensemble de champs déclare ses relations — les leçons d'un cours, les lignes d'une commande — avec l'ensemble de
champs des enregistrements liés :

```php
use Phil\CustomFields\Relation;

$lesson = new FieldSet([new Field('minutes', FieldType::Integer, 'Minutes')]);
$course = new FieldSet([
    new Field('length', FieldType::Formula, 'Length in hours', formula: 'sum(lessons.minutes) / 60', scale: 1),
    new Field('lessons_count', FieldType::Formula, 'Lessons', formula: 'count(lessons)', scale: 0),
], [new Relation('lessons', $lesson)]);

$record = $validator->validate($course, $input, ['lessons' => $lessonRecords])->record();
```

Les enregistrements liés sont les valeurs `Record` que le validateur a données pour eux. `sum` d'aucun enregistrement
vaut 0, `count` est leur nombre, et `avg`, `min` et `max` d'aucun nombre valent `null` ; les valeurs qui ne sont pas
des nombres sont ignorées. Un champ lié lu par un agrégat est un nombre et jamais secret. Une validation lit au plus
10 000 enregistrements d'une relation, ce que l'argument `maxRelated` de `Validator` change, de 1 à 1 000 000.

## Ordre et cycles

Une formule peut lire d'autres formules : l'ensemble de champs calcule chacune après les formules qu'elle lit, quel que
soit leur ordre d'affichage (`FieldSet::$formulaOrder`). Une formule qui dépend d'elle-même, directement ou par
d'autres, est refusée avec le chemin du cycle.

## Limites

Une formule compte au plus 1 024 octets, 256 nœuds et 32 niveaux d'imbrication, et des noms d'au plus 64 caractères ;
une erreur d'analyse donne `InvalidFormula`, dont l'`offset` est l'octet où l'analyseur s'est arrêté, pour le curseur
d'un éditeur. L'analyse lit chaque octet une fois, et le calcul visite chaque nœud une fois, plus une fois par
enregistrement lié pour un agrégat. Une formule n'appelle aucune fonction PHP de l'application, ne lit aucun état
global et n'a pas de boucles.

`Formula::parse()` et `Formula::evaluate()` fonctionnent aussi seules, pour un éditeur de formules qui essaie un
brouillon sur des valeurs d'essai : une valeur manquante se lit `null`.
