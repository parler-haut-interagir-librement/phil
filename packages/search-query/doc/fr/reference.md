<!-- phil-dev source-sha256=4cb249511a124c074c75d1d3746d963d5acb045359ed733598894c65a3bede42 -->
# Référence

Chaque type public, relatif à `Phil\SearchQuery`. Ceux de `Reading`, que le code marque `@internal`, ne font pas
partie de l'API.

## Lire

| Type | Rôle |
|---|---|
| `QueryParser` | `parse()` donne la `Query` d'un texte tapé. |
| `Syntax` | Les champs, et si les étiquettes sont lues ; `field()`, `nearest()`. |
| `Field` | Un champ : `text()`, `choice()`, `flag()`, `number()`, `date()`, `path()` ; `named()`, `spelled()`, `single()` ; `choices()`, `choiceSpelled()`, `maxValues()`, `accepts()`. |
| `FieldKind` | `Text`, `Choice`, `Flag`, `Number`, `Date`, `Path`. |
| `ParserLimits` | Les bornes d'un texte, avec leurs constantes `MAX_*` ; `PROBLEMS`, `SUGGESTIONS`. |

## La requête

| Type | Rôle |
|---|---|
| `Query` | `clauses`, `problems` ; `texts()`, `plainText()`, `filters()`, `labels()`, `selection()`, `option()` ; `isEmpty()`, `isComplete()`, `onlyExcludes()` ; `with()`, `without()` ; en chaîne, le texte à taper. |
| `Clause` | Ce que partagent `Text`, `Filter` et `Label` : `excluded`, `span`, `write()`. |
| `Text` | Un mot ou une phrase : `word()`, `phrase()` ; `text`, `phrase`. |
| `Filter` | Un `field` et ses `values`. |
| `Label` | Un `name`, un `operator` et une `value` ; `number()`. |
| `LabelOperator` | `Equal`, `Different`, `Less`, `AtMost`, `More`, `AtLeast`, `Contains` ; `isOrdering()`. |
| `Selection` | Ce qui est demandé d'un champ : `all`, `any`, `none` ; `isEmpty()`. |

## Valeurs

| Type | Rôle |
|---|---|
| `Value\FilterValue` | Leur interface à toutes : `write()`. |
| `Value\TextValue` | Le `text` d'un texte, d'un choix ou d'un chemin. |
| `Value\FlagValue` | `on`. |
| `Value\NumberRange` | `min`, `max`, `minExcluded`, `maxExcluded` ; `exactly()`, `between()`, `atLeast()`, `moreThan()`, `atMost()`, `lessThan()` ; `contains()`. |
| `Value\DateRange` | `from`, `to` ; `on()`, `between()`, `since()`, `until()` ; `startsAt()`, `endsBefore()`, `contains()`. |

## Problèmes

| Type | Rôle |
|---|---|
| `Problem` | Une sorte, `kind`, une place, `span`, le `text` tapé là, les `parameters` de son message ; `message()`, `DOMAIN`. |
| `ProblemKind` | Pourquoi, chacun étant la clé d'un message ; `leavesOut()`, `english()`. |
| `Span` | Une place : `offset` et `length` en caractères, `utf16Offset` et `utf16Length` pour un navigateur ; `of()`. |

## Exceptions

Un texte tapé n'en lance aucune.

| Type | Lancée quand |
|---|---|
| `Exception\SearchQueryException` | leur interface à toutes |
| `Exception\InvalidSyntax` | un champ ou une syntaxe est mal déclaré |
| `Exception\InvalidLimits` | une borne de `ParserLimits` est hors de son intervalle |
| `Exception\InvalidClause` | une clause ou une valeur construite est telle qu'aucun texte tapé ne la donnerait |
