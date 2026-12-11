<!-- phil-dev source-sha256=6a2c720a26cb9d1547788940962381edf5bfd9fe3a19c9fba54f4ea71921a173 -->
# Questions

Une `Question` est une version d'une question de la banque : son identifiant, sa version, son énoncé, son
`Interaction` — le type, les options et les réponses attendues —, la rétroaction montrée une fois la réponse donnée, le
stimulus qu'elle partage et jusqu'à 20 étiquettes. Les identifiants font de 1 à 64 lettres minuscules, chiffres, `_`,
`.` et `-` ; les textes sont en UTF-8 et de longueur bornée.

## Les neuf types

Le vocabulaire suit les interactions de QTI 3.0, utilisé comme liste de contrôle ; le format de la bibliothèque est le
sien.

| Type | Interaction | La réponse qu'elle lit | Crédit partiel qu'elle déclare |
|---|---|---|---|
| `single_choice` | `ChoiceInteraction`, de 2 à 50 choix, un seul bon | un identifiant de choix | tout ou rien |
| `multiple_choice` | `ChoiceInteraction` avec `multiple` | une liste d'identifiants de choix, gardés une fois dans l'ordre de la question | tout ou rien, bonnes moins mauvaises |
| `true_false` | `TrueFalseInteraction` | `true` ou `false` | tout ou rien |
| `short_answer` | `ShortAnswerInteraction`, de 1 à 20 `AnswerPattern` | un texte jusqu'à sa longueur, 200 par défaut | tout ou rien, par partie |
| `numeric` | `NumericInteraction`, un `Decimal`, sa tolérance et son `Unit` s'il y a lieu | un décimal, avec un point ou une virgule, et une unité pour une question qui en a une | tout ou rien |
| `matching` | `MatchingInteraction`, de 2 à 30 prémisses et de 2 à 30 cibles | la cible de chaque prémisse, par identifiant | tout ou rien, par partie |
| `ordering` | `OrderingInteraction`, de 2 à 30 éléments dans le bon ordre | chaque identifiant d'élément une fois, dans un ordre | tout ou rien, par partie, enchaînements |
| `cloze` | `ClozeInteraction`, un texte de 1 à 30 trous `[[id]]`, chacun un `Gap` | le texte de chaque trou, par identifiant | tout ou rien, par partie |
| `essay` | `EssayInteraction`, une longueur et les consignes des correcteurs | un texte non vide jusqu'à sa longueur | par partie, la note donnée à la main |

Le premier crédit partiel d'un type est sa valeur par défaut. Une question qui en déclare un que son type n'accepte pas
est refusée par une `InvalidQuestion`.

Une question d'ordre notée par partie compte les éléments à leur place ; notée par `transitions`, elle compte les
paires d'éléments consécutifs qui se suivent comme dans le bon ordre, où que la paire se trouve, sur un de moins que le
nombre d'éléments. Pour « écrire, réviser, imprimer, distribuer », la réponse « imprimer, distribuer, écrire, réviser »
garde deux enchaînements sur trois, là où la note par partie n'en donnerait aucun : l'étape `ordering.transitions`
donne les positions des paires gardées, pour qu'un écran les marque.

### Unités d'une question numérique

Une question numérique peut nommer l'`Unit` de son nombre attendu : `mm`, `cm`, `dm`, `m`, `km` pour une longueur,
`mg`, `g`, `kg`, `t` pour une masse, `ms`, `s`, `min`, `h`, `d` pour une durée, `mL`, `cL`, `dL`, `L` pour un volume, le
litre aussi en minuscule. Une réponse peut alors suivre son nombre d'une unité, `150 cm` ; sans unité, elle est dans
celle de la question. Avec `equivalentUnits`, une réponse dans une autre unité de la même grandeur est convertie
exactement avant d'être comparée, et l'étape `numeric.converted` montre la conversion : pour 1,5 m, `150 cm` obtient les
points et `15 cm` montre `0.15 m`. Une réponse dans une unité d'une autre grandeur n'obtient rien, avec l'étape
`numeric.dimension`, et une réponse dans une autre unité que la question n'admet pas, avec `numeric.unit_refused`. Une
unité inconnue est refusée avec `answer.unknown_unit`. Les températures sont laissées de côté : leurs échelles n'ont pas
le même zéro.

## Lire une réponse

`Interaction::answer()` lit ce qu'envoie un formulaire ou un document et renvoie une `Answer` de la forme que la
question attend, ou lance une `InvalidAnswer` dont la `reason` est un court code qu'un écran traduit —
`answer.unknown_choice`, `answer.not_a_number`, `answer.too_long`… —, jamais la réponse elle-même. Seule une réponse
que la question a lue est notée.

- Une **réponse courte** est comparée une fois ses extrémités rognées, ses autres espaces réduits et sa casse ramenée à
  la minuscule, sauf si la question la garde. Dans un motif, `*` représente n'importe quel texte, trois fois au plus ;
  le reste est littéral. La réponse obtient la part du meilleur motif auquel elle correspond, en pourcentage.
- Un **nombre** est lu comme un décimal exact et comparé à l'attendu dans la tolérance, bornes comprises : 3,14 avec une
  tolérance de 0,01 accepte de 3,13 à 3,15.
- Un **trou** accepte de 1 à 10 textes, comparés comme une réponse courte l'est, sans jokers.

## Crédit partiel

| Crédit partiel | Part des points |
|---|---|
| `all_or_nothing` | tous pour une réponse entièrement bonne, aucun autrement |
| `per_part` | les paires, positions ou trous justes sur leur nombre ; le pourcentage du motif correspondant ; la note donnée à la main |
| `right_minus_wrong` | les bons choix cochés moins les mauvais, sur les bons, jamais sous zéro |

## Stimuli

Un `Stimulus` est un texte que plusieurs questions partagent — un passage, un tableau, un cas —, montré une fois
au-dessus d'elles. Une question nomme son stimulus par identifiant ; la tentative garde la version du stimulus qu'elle a
montrée, comme elle garde celle de la question.

## Ce qu'un écran montre

`presentation()` donne ce qu'un écran montre avant que la réponse soit définitive : les choix, les prémisses et les
cibles, les éléments à ordonner, le texte coupé à ses trous, les longueurs. Elle ne contient jamais les réponses
attendues. Les cibles d'une question d'appariement et les éléments d'une question d'ordre viennent dans l'ordre d'une
graine — `Attempt::seedFor()`, l'identifiant de la tentative avec celui de la question —, le même sur chaque page de la
tentative, et une question d'ordre n'est jamais montrée dans son bon ordre. Deux questions dont les choix partagent des
identifiants ne sont ni ordonnées ni tirées pareil.

### Tirer les choix d'un choix unique

Un choix unique peut garder une réserve de mauvais choix et ne montrer à chaque tentative qu'une partie d'entre eux :
`draw` est le nombre de choix qu'une tentative montre, deux au moins, le bon toujours parmi eux, les mauvais tirés par
la graine de la tentative et montrés dans l'ordre de l'autrice. `shown()` donne les choix d'une graine ;
`answerShown()` lit une réponse comme `answer()` et refuse avec `answer.unknown_choice` un choix que la tentative n'a
pas montré. Un choix multiple ne tire pas ses choix.

Une réserve plus petite que le tirage montre tous ses choix : `drawShortfall()` donne un `DrawShortfall` — les choix
disponibles et le nombre demandé —, pour que l'autrice corrige la question avant qu'une tentative la montre.

`solution()` donne les réponses attendues, montrées une fois la réponse définitive. Les consignes d'une dissertation
sont destinées à ses correcteurs et ne figurent dans aucune des deux.
