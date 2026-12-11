<!-- phil-dev source-sha256=7a8cc6dbac483f56098f947f3f930d3fa6e1b873d1ba501cd9bd1fb5b00fc0b4 -->
# Notation

## Nombres exacts

Les points, les tolérances, les pénalités et les notes de passage sont des `Decimal` : lus à partir d'un texte d'au plus
9 chiffres avant la virgule et 6 après, tenus en millionièmes entiers, jamais en nombres à virgule flottante. Une part
des points est une `Fraction` entre 0 et 1, gardée réduite : deux trous justes sur trois valent 2/3. Un produit ou un
quotient est arrondi au millionième, en s'éloignant de zéro à mi-chemin, une seule fois par note ; une opération qui
sortirait de la plage lance une `InvalidDecimal`.

## L'explication

Chaque interaction renvoie un `Credit` : une part avec les `Step` qui l'expliquent, ou en attente d'une personne. Une
étape est un code qu'un écran traduit, avec ses paramètres — décomptes, parts, points —, jamais le texte d'une réponse.

| Code | Paramètres | Se dit de |
|---|---|---|
| `choice.right`, `choice.wrong` | `count`, `of` | les bons choix cochés sur les bons, les mauvais choix cochés |
| `partial.right_minus_wrong` | `share` | la part de plusieurs choix |
| `true_false.right`, `true_false.wrong` | — | un énoncé vrai ou faux |
| `short_answer.match`, `short_answer.no_match` | `pattern`, `percent` | le motif correspondant, à partir de 1 |
| `numeric.within`, `numeric.outside` | `tolerance` | un nombre |
| `numeric.converted` | `from`, `to` | une réponse dans une unité équivalente, convertie dans celle de la question |
| `numeric.dimension` | `unit`, `dimension`, `expected` | une réponse dans une unité d'une autre grandeur |
| `numeric.unit_refused` | `unit`, `expected` | une réponse dans une autre unité que la question n'admet pas |
| `matching.right`, `ordering.right`, `cloze.right` | `count`, `of` | les paires, positions ou trous justes |
| `ordering.transitions` | `count`, `of`, `after` | les enchaînements gardés, `after` donnant la position du premier élément de chaque paire, à partir de 1, séparées par des virgules |
| `manual.pending`, `manual.marked` | `mark`, `of` | une réponse notée à la main |
| `certainty` | `level`, `right`, `wrong` | la certitude donnée et ses facteurs |
| `interactive.try` | `try`, `penalty` | l'essai qui compte et ce qu'il a coûté |
| `unanswered` | — | une question laissée sans réponse |
| `mark` | `mark`, `of` | la note sur la note maximale |

## Les comportements

| Comportement | Construit par | Note |
|---|---|---|
| Différé | `Behaviour::deferred()` | chaque réponse une fois la tentative terminée : les points fois la part |
| Selon la certitude | `Behaviour::deferred(true)` | les points fois la part fois le facteur d'une bonne réponse à la certitude donnée, plus les points fois la part manquée fois le facteur d'une mauvaise |
| Interactif | `Behaviour::interactive($maxTries, $penalty)` | chaque essai : les points fois sa part moins la pénalité fois les essais qui le précèdent, jamais sous zéro ; le meilleur essai compte |

Le mode interactif permet de 1 à 10 essais par question ; la pénalité est une part des points de 0 à 1. Un essai est
refusé une fois les essais épuisés ou lorsqu'un essai a obtenu tous les points.

### Notation selon la certitude

La personne dit à quel point elle est sûre de chaque réponse. Seule une vraie certitude rapporte :

| Certitude | Juste | Fausse |
|---|---|---|
| `Certainty::Low` | 1 × les points | 0 |
| `Certainty::Medium` | 2 × les points | −2 × les points |
| `Certainty::High` | 3 × les points | −6 × les points |

Une réponse partielle pèse les deux facteurs dans un seul rapport, arrondi une fois. La note maximale d'une question
est le triple de ses points, et une note peut être négative ; une dissertation ne demande aucune certitude et garde ses
points comme note maximale.

## Le correcteur

`Grader::grade()` note une tentative avec les versions des questions qu'elle a montrées et le comportement avec lequel
elle a démarré, et renvoie un `AttemptResult` : le `ItemResult` de chaque question — sa note, sa note maximale, ses
étapes, si elle a reçu une réponse —, le total des notées, le total maximal, si des réponses attendent une personne et
si la tentative est réussie — inconnu tant que des réponses attendent ou sans note de passage. Une question laissée sans
réponse obtient zéro. `credit()` donne le crédit de la dernière réponse enregistrée, comme un écran le montre après un
essai.

## Statistiques

`ItemStatistics::of()` lit des tentatives notées et ne change rien. Pour chaque version d'une question, elle donne la
**facilité** — la part moyenne de sa note maximale obtenue, de 0 à 1 — et la **discrimination** — la facilité parmi les
27 % des tentatives aux totaux les plus élevés moins la facilité parmi les 27 % aux totaux les plus bas, de −1 à 1 —,
inconnue sous quatre tentatives. Les égalités sont ordonnées par l'identifiant de la tentative, de sorte que les mêmes
tentatives donnent toujours les mêmes chiffres. `QuestionStatistics::distinguishesPoorly()` dit si une question
distingue trop peu les plus forts des plus faibles pour être gardée telle quelle, sous 0,2 à moins que l'application
choisisse un autre seuil. Les réponses qui attendent une personne ne comptent dans aucun des deux chiffres.

`DistractorAnalysis::of()` lit des tentatives et ne change rien. Pour chaque version d'une question à choix ou de type
vrai ou faux répondue dans quatre tentatives au moins, sa `DistractorTable` compte, choix par choix dans l'ordre de
l'auteur, combien du groupe fort et du groupe faible l'ont choisi, et combien de chacun ont laissé la question sans
réponse. Les groupes sont les 27 % des tentatives à chaque bout, comme pour la discrimination, classées par leur total
sans la note de cette question, de sorte que la question ne classe pas les tentatives qui la jugent ; les égalités
suivent l'identifiant de la tentative. Un choix multiple compte chaque choix coché. Une tentative interactive compte son
premier essai, puisque les suivants suivent la rétroaction. Chaque `ChoiceCount` donne aussi combien de chaque groupe
ont vu le choix, `upperShown` et `lowerShown` : tout le groupe, sauf si la question tire ses choix ; un choix laissé
hors du tirage d'une tentative ne compte alors que parmi les tentatives qui l'ont vu. `DistractorTable::toReview()`
donne les mauvais choix qui attirent une plus grande part du groupe fort que du groupe faible, chaque part sur les
tentatives qui ont vu le choix : « B : 12 sur 20 » contre « B : 3 sur 20 » quand le corrigé désigne C invite à vérifier
si la consigne défend aussi B, avant de changer le corrigé.

## Accord entre deux correctrices

`MarkerAgreement::of()` compare les notes que deux correctrices ont données aux mêmes copies, chacune un tableau de
`Decimal` par identifiant de copie — une copie est ce que l'application a fait noter deux fois, comme la composition
d'une tentative. Seules les copies notées par les deux sont comparées, comme le fait `kappa2` de R : `agreed` donne
celles qui ont la même note, `disagreements` les autres, chacune un `Disagreement` avec les deux notes à relire
ensemble, et `awaiting` les copies qui attendent encore leur seconde note, gardées à part. `percent()` est l'accord
exact sur `comparable()`, sans correction pour le hasard : « accord exact sur 12 des 16 copies comparables (75 %) ».
Il est nul tant qu'aucune copie n'a ses deux notes.
