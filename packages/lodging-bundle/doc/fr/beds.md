<!-- phil-dev source-sha256=277cd152f57f632afb3bba39c9ffd8abef8bc790775fb3b577963547444ebd60 -->
# Lits

## Chambres et lits

Une `Room` a de 1 à 64 lits et les caractéristiques qu'elle offre (`RoomFeature`). Un `Bed` a un type :

| Type | Couche | Note |
|---|---|---|
| `single` | 1 | Par défaut. |
| `double` | 2 | Partagé seulement par des invités qui se sont demandés. |
| `lower_bunk` | 1 | |
| `upper_bunk` | 1 | Refusé à un invité qui a déclaré `no_upper_bunk`. |
| `cot` | 1 | |

Chaque lit est une ressource de phil/reservation, ouverte chaque nuit, qui accueille autant d'invités qu'il en
couche ; les invités déjà dedans sont ses réservations.

## Un lit donné à la main

`Lodging::assign()` donne un lit à un invité, à la place de celui qu'il avait :

```php
$lodging->assign('summer-weekend', 'u-104', 'cabin-1', 'low');
```

`BedBoard` vérifie la demande et donne chaque raison de la refuser, dans un `BedUnavailable` qui porte le `BedCheck` :

| Refus | Quand |
|---|---|
| `need_not_met` | Il manque à la chambre une caractéristique dont l'invité a besoin. |
| `upper_bunk` | Le lit est un lit superposé du haut et l'invité ne peut pas grimper. |
| `occupied` | Un autre invité y est l'une des nuits, et il n'en couche pas plus ; `conflicts` les nomme. |
| `shared_with_stranger` | Un lit double avec un invité que les deux ne se sont pas demandé ; `conflicts` les nomme. |

Un invité, une chambre ou un lit inconnu est un `InvalidLodging`.

## Le plan

`Lodging::plan()` donne un lit à chaque invité qui n'en a pas encore, garde les lits qu'il donne et rend un
`LodgingPlan` :

```php
$plan = $lodging->plan('summer-weekend', Seed::random());

$plan->assignments;   // BedAssignment for each guest placed
$plan->unplaced;      // UnplacedGuest for each guest left out, with the reason
$plan->seed;          // the same seed, stays and rooms give the same plan
```

`LodgingPlanner` construit un problème de phil/assignment et le résout avec l'affectation à coût minimal, qui place
autant d'invités qu'il est possible, aux meilleurs rangs :

- chaque chambre est une place aussi grande que ses lits libres ; un lit est libre quand personne n'y dort l'une des
  nuits des invités planifiés ;
- les invités qui se sont demandés, et ceux qui leur sont liés de la même façon, forment un seul candidat, placé dans
  la même chambre ; une demande qu'un invité a faite et que l'autre n'a pas faite n'est jamais suivie. Un groupe plus
  grand que la plus grande chambre n'est pas formé : ses invités sont planifiés un par un ;
- les choix d'un candidat sont les chambres qui ont assez de lits libres, chaque caractéristique dont ses invités ont
  besoin, et autant de lits du bas que d'invités qui ne peuvent pas grimper : d'abord les chambres nommées par le plus
  grand nombre de ses invités, puis par la plus petite somme des rangs qu'ils leur ont donnés, puis dans l'ordre de
  l'inventaire ;
- dans une chambre, dans l'ordre des invités, ceux qui ne peuvent pas grimper reçoivent d'abord les lits du bas, et
  les autres d'abord les lits superposés du haut.

Le plan est prudent plutôt que serré : chaque invité planifié prend un lit à lui, un lit double compris, même quand les
nuits de deux invités ne se croisent pas. Les lits doubles se partagent à la main.

| Raison laissé de côté | Quand |
|---|---|
| `no_room_meets_needs` | Aucune chambre avec assez de lits libres ne répond à chaque besoin de l'invité, ou de son groupe. |
| `no_room_left` | Des chambres répondent aux besoins, mais d'autres ont pris leurs lits. |
| `no_lower_bed` | La chambre où l'invité a été placé n'a plus de lit du bas pour lui. |

Un problème au-delà des limites ou du budget de travail de phil/assignment lance son `AssignmentException`.

## Les blocs de chambres

Un `RoomBlock` liste les chambres qu'un hôtel réserve pour l'événement jusqu'à sa date de libération. Dès cette date,
dans le fuseau horaire de l'horloge, `Lodging::releasedRooms()` liste les chambres des blocs de l'événement où personne
n'a reçu de lit, et `plan()` les laisse de côté : elles sont retournées à l'hôtel. Une chambre dans deux blocs est
listée une fois.
