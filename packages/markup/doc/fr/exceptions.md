<!-- phil-dev source-sha256=8f804ebbce41299c5649d07ab3ab0e46532115036c37f89dd3a4ebf85de905f8 -->
# Exceptions

Chaque exception de la bibliothèque implémente `Phil\Markup\Exception\MarkupException`.

| Exception | Étend | Lancée quand |
|---|---|---|
| `InputTooLarge` | `InvalidArgumentException` | Une source est plus longue que le plafond du lecteur ou de `DefaultCompiler` à qui on la donne (`maxBytes`, 1 Mio par défaut, 4 Mio pour UJO), ou un HTML plus long que le plafond du purificateur (`maxBytes`, 4 Mio par défaut) ; `$bytes` et `$limit` donnent les deux longueurs |
| `InputTooComplex` | `InvalidArgumentException` | Une source Markdown compte plus de lignes que le budget de son lecteur (`maxLines`, 100 000 par défaut), ou les tableaux d'une source plus de cellules que le budget de son lecteur ou de `DefaultCompiler` (`maxTableCells`, 16 384 par défaut), ou les variables d'une source BBCode ou wiki se développent en plus d'octets que le plafond de son lecteur, `maxBytes`, ou une source Markdown ou BBCode donne plus de nœuds que `maxNodes`, 32 768 par défaut, ou le document d'une source dépasse une limite de `phil/ujo` ; `$budget` nomme le budget, `lines`, `cells`, `expansion`, `nodes` ou `document`, et `$limit` sa valeur |
| `InvalidSource` | `InvalidArgumentException` | Une source UJO n'est pas du JSON, enfreint la structure d'un document, ou contient un bloc d'un type inconnu ou dont les données enfreignent son type |
| `MissingExtension` | `LogicException` | `AmmoniaPurifier::defaultPolicies()` est appelé là où l'extension `ammonia` de PHP n'est pas chargée ; `$extension` la nomme |
| `UnknownFormat` | `InvalidArgumentException` | On demande à un compilateur un format qu'aucun lecteur ne connaît ; ou un module complémentaire donne à `DefaultCompiler` un nom qui est déjà un format, ou qui n'est pas fait de 1 à 16 lettres minuscules, chiffres et traits d'union commençant par une lettre |

Le message nomme le format et ce qui ne va pas, par exemple `The ujo source cannot be read: …`, suivi du message de
`phil/ujo`, gardé comme exception précédente. `UnknownFormat` nomme le format et les formats que connaît le compilateur,
`The format "textile" is not known; use one of: markdown, html, …`, et les garde dans `$known`.

Les lecteurs des formats qu'écrivent les personnes (Markdown, BBCode, les wikis) ne lancent jamais d'exception à cause de
ce que dit une source, sauf pour ses budgets : tout texte est un document, et une construction mal formée est du texte.
`DefaultCompiler::compile()` et `compileFor()` lancent `InvalidSource` pour le seul format `ujo` ; le HTML et le texte
brut n'en lancent jamais non plus.

Chaque lecteur, et `DefaultCompiler` dans tous les formats, refuse par `InputTooLarge` une source plus longue que son
plafond, `The input is 1048577 bytes long, above the limit of 1048576 bytes.`, avant d'en lire un octet : une source
n'est jamais coupée pour y tenir. Voir [Le plafond d'une source](analyser.md#le-plafond-dune-source). Chaque purificateur refuse de la même façon un HTML plus
long que son plafond, avant qu'un assainisseur le voie : voir
[Le plafond d'un HTML purifié](reference.md#le-plafond-dun-html-purifie). Le lecteur Markdown refuse par
`InputTooComplex`, `The input holds more than 100000 lines.`, une source qui compte plus de lignes que son budget,
avant de les construire : voir [Le budget de lignes de Markdown](analyser.md#le-budget-de-lignes-de-markdown). Chaque
lecteur d'un format à tableaux refuse par `InputTooComplex`, `The tables of the input hold more than 16384 cells.`, une
source dont les tableaux comptent plus de cellules que son budget, dès qu'il en compte une de trop : voir
[Le budget de cellules de tableau](analyser.md#le-budget-de-cellules-de-tableau). Chaque lecteur de BBCode ou d'un
wiki refuse par `InputTooComplex`, `The variables of the input expand to more than 1048576 bytes.`, une source dont
les variables, chaque usage compté, se développent en plus d'octets que son plafond, avant de copier l'usage de trop :
voir [Le budget des variables](analyser.md#le-budget-des-variables).
