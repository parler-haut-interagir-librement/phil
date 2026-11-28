<!-- phil-dev source-sha256=105dbce9e05b196f139209fcbdc876e03f027db9a4a6a9da9a823f4e30bcb823 -->
# Tirage

## Règles

`Constraints` détient qui ne peut pas offrir à qui. Chaque méthode donne de nouvelles règles et laisse les anciennes
telles quelles.

| Méthode | Interdit |
|---|---|
| `forbid($giver, $receiver)` | Un seul sens : le donneur peut encore recevoir de ce receveur. |
| `forbidMutual($a, $b)` | Les deux sens entre deux personnes. |
| `forbidAll($pairs)` | Plusieurs sens à la fois, à partir de valeurs `Pair`. |
| `keepApart(...$members)` | Tout cadeau entre deux membres d'un même groupe : un couple, un foyer, une équipe. |
| `keepApartAll($groups)` | Plusieurs groupes à la fois. |
| `avoidRepeating($previousDraw)` | Chaque cadeau d'un tirage antérieur ; appelez-la une fois par année antérieure à garder. |

`allows($giver, $receiver)` répond pour une paire ; personne ne peut s'offrir un cadeau à soi-même, sans règle. Des
règles peuvent nommer des personnes absentes d'un tirage donné : ces règles ne s'appliquent simplement pas. Un ensemble
de règles contient au plus 100 000 paires interdites et appartenances à un groupe ensemble (`Constraints::MAX_RULES`) ;
une paire déjà interdite, ou d'une seule personne, n'ajoute rien.

## Boucles

Suivez les cadeaux à partir de n'importe quel donneur — Ana offre à Ben, qui offre à Chloé, … — et la chaîne revient à
Ana : c'est une boucle. Un tirage est fait d'une ou de plusieurs boucles. `CyclePolicy` choisit leur forme :

| Politique | Donne |
|---|---|
| `PreferSingleCycle`, la valeur par défaut | Une seule boucle passant par tout le monde quand on en trouve une ; sinon un tirage complet avec aussi peu de boucles que l'on a pu en joindre. |
| `SingleCycle` | Une seule boucle passant par tout le monde, ou `NoValidDraw`. |
| `AnyCycles` | Tout tirage complet, y compris deux personnes qui s'offrent mutuellement des cadeaux. |

Une seule boucle signifie qu'aucun petit groupe ne s'offre des cadeaux entre ses seuls membres, et que personne
n'offre à la personne qui lui offre — sauf s'il n'y a que deux participants. `Draw::cycles()`, `isSingleCycle()` et
`hasMutualPairs()` lisent la forme d'un tirage.

## Comment un tirage se trouve

Les participants sont d'abord triés par ordre d'octets, si bien que l'ordre dans lequel ils arrivent ne change jamais
le résultat pour un état donné du générateur. Ensuite :

1. Chaque participant doit avoir quelqu'un à qui offrir et quelqu'un de qui recevoir : sinon `NoValidDraw` le nomme —
   `nobodyToGiveTo` ou `nobodyToReceiveFrom`.
2. Pour une seule boucle, les participants sont brassés et chacun offre au suivant, le dernier au premier. Le premier
   brassage qui ne brise aucune règle est le tirage : chaque boucle unique permise est également probable. Pour tout
   tirage complet, une permutation brassée est vérifiée de la même façon, et chaque tirage permis est également
   probable.
3. Quand `shuffleAttempts` brassages (200 par défaut) brisent tous une règle, un appariement des donneurs aux receveurs
   par chemins augmentants trouve un tirage complet, ou prouve qu'il n'en existe aucun — alors `NoValidDraw::noDraw()`.
   Les donneurs et leurs receveurs sont pris dans un ordre brassé, si bien que chaque tirage permis peut sortir, mais
   pas avec des chances égales.
4. Pour une seule boucle, les boucles de ce tirage sont jointes deux à deux : quand un donneur d'une boucle peut prendre
   le receveur d'un donneur d'une autre boucle, et que ce donneur peut prendre le receveur du premier, échanger leurs
   receveurs joint les deux boucles. On examine au plus `searchBudget` paires (2 000 000 par défaut). Quand aucun
   échange ne joint les boucles restantes, `SingleCycle` lance `NoValidDraw::searchExhausted()`, et `PreferSingleCycle`
   garde le tirage avec ses boucles restantes.

Les règles usuelles — couples, foyers, quelques paires interdites, cadeaux de l'an dernier — laissent la plupart des
cadeaux permis, et l'étape 2 réussit en quelques brassages. Des règles si serrées que chaque personne ne peut offrir
qu'à deux ou trois autres peuvent contenir une boucle unique que la jonction de l'étape 4 ne trouve pas ;
`PreferSingleCycle` donne alors quand même un tirage complet.

Le coût est borné : construire les cadeaux permis lit les règles une fois, au plus un million de paires pour mille
participants ; les brassages coûtent `shuffleAttempts` passes ; l'appariement coûte au plus une recherche dans les
cadeaux permis par participant ; la jonction s'arrête à son budget. Mille participants en foyers de quatre se tirent en
une soixantaine de millisecondes, et en moins d'un dixième de seconde avec la moitié d'entre eux dans un seul groupe.

## Aléa

`draw()` prend un `Random\Randomizer` ; sans lui, il utilise la source sécurisée du système (`Random\Engine\Secure`),
si bien que personne ne peut prédire un tirage à partir des précédents. Un test passe un moteur à germe ; un tirage
vérifiable passe le moteur d'un `DrawSeed`, comme l'expliquent les [tirages vérifiables](verifiable-draws.md).

## Quand il n'y en a aucun

| Exception | Signifie | Ce que l'organisateur peut faire |
|---|---|---|
| `NoValidDraw::nobodyToGiveTo` | Les règles empêchent une personne (dans `participant`) d'offrir à qui que ce soit. | Assouplir ses règles. |
| `NoValidDraw::nobodyToReceiveFrom` | Les règles empêchent tout le monde d'offrir à une personne. | Assouplir les règles qui la concernent. |
| `NoValidDraw::noDraw` | Aucun tirage complet n'existe, par exemple un groupe contenant plus de la moitié des participants. | Scinder le groupe, ou ajouter des gens. |
| `NoValidDraw::searchExhausted` | Aucune boucle unique n'a été trouvée. | Permettre plusieurs boucles, ou assouplir les règles. |

Une entrée invalide — moins de deux ou plus de 1 000 participants, un identifiant listé deux fois ou hors limites —
lance plutôt `Exception\InvalidInput`.
