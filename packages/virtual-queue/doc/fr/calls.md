<!-- phil-dev source-sha256=16875ce1c59f265badc63e02a7acf2d9ae4f1fef36c73359a8fed49612826a28 -->
# Appels

## L'arrivée

`Line::join()` donne un billet à un groupe et le retourne, numéroté à partir de 1 dans l'ordre d'arrivée.
L'identifiant est celui de l'application : un `TicketCode` pour un visiteur sans compte, ou un identifiant à elle. Il
commence par une lettre ou un chiffre ASCII, puis des lettres, des chiffres, `_`, `.`, `:` ou `-`, 64 caractères au
plus ; tout le reste lève `InvalidInput`.

La file refuse un groupe par `JoinRefused`, dont la `reason` est un `Refusal`, vérifié dans cet ordre :

| `Refusal` | Quand |
|---|---|
| `Closed` | Le personnel a fermé la file avec `close()`. |
| `Full` | La file a donné autant de billets que sa capacité. |
| `PartySize` | Le groupe compte moins d'une personne ou plus que `maxPartySize`. |
| `Duplicate` | L'identifiant tient déjà un billet dans la file. |

Fermer une file arrête seulement les nouveaux billets ; les billets donnés sont encore appelés et servis. `open()`
laisse les visiteurs entrer de nouveau. Les billets restent dans la file une fois servis, manqués ou partis : une file
est bornée par sa capacité, et le rythme se mesure sur les groupes servis.

## L'appel par places

`Line::callNext($seats, $now)` appelle les groupes suivants en attente, dans l'ordre d'arrivée, jusqu'à ce que les
places soient prises. Un groupe plus grand que les places qui restent arrête l'appel : personne ne le dépasse, et il
est appelé le premier quand assez de places se libèrent. Avec `fillGaps: true`, les groupes plus petits derrière lui
prennent plutôt les places qui restent — la file des personnes seules d'un manège —, et le grand groupe garde sa place
pour l'appel suivant.

```php
$line->callNext(8, $now);                  // parties of 2, 3 and 3
$line->callNext(4, $now, fillGaps: true);  // a party of 6 waits; parties of 1 and 2 behind it go
```

Chaque billet appelé reçoit `calledAt` et `returnBy`, la fin de sa fenêtre de retour. L'application avise chaque
visiteur, par les identifiants qu'elle reçoit.

`Line::call($id, $now)` appelle un billet en attente hors de son tour et hors de son groupe : un visiteur avec un
besoin, un groupe que le personnel case.

## Les groupes d'embarquement

Avec `groupSize`, les billets 1 à `groupSize` forment le groupe 1, les suivants le groupe 2, et ainsi de suite. Seuls
les billets des groupes ouverts sont appelés et reçoivent un rappel ; `openNextGroup()` ouvre le suivant, jusqu'au
dernier groupe que permet la capacité. Le personnel ouvre un groupe quand la file s'épuise, ou à des heures annoncées.
Les groupes conviennent à une journée dont la demande dépasse ce qu'elle peut servir : les visiteurs savent tôt dans
quel groupe ils sont, au lieu de surveiller une longue file.

## La fenêtre de retour

Un visiteur appelé a `returnWindow` secondes pour venir. `Line::expire($now)` marque manqué chaque billet appelé dont
la fenêtre a pris fin avant maintenant et les retourne ; l'application l'exécute avant chaque appel, ou selon un
horaire. Un billet appelé à 10 h avec une fenêtre de dix minutes est encore appelé à 10 h 10, et manqué à partir de
10 h 10 et une seconde.

`Line::requeue($id)` remet un billet manqué dans la file avec son numéro, à la place qu'il avait, pour qu'il soit appelé
de nouveau avant les billets derrière lui — le visiteur qui revient un peu en retard. Un billet revient au plus
`maxRequeues` fois ; ensuite, `InvalidTransition` est levée.

## Demander plus de temps

`Line::stepBack($id, $places, $now)` laisse les groupes suivants en attente passer devant un visiteur qui n'est pas
prêt : son billet va derrière autant d'entre eux que demandé, ou à la fin quand il y en a moins, et garde son numéro. Un
billet appelé attend de nouveau, et son prochain appel ouvre une nouvelle fenêtre de retour ; sans personne derrière
lui, il garde sa place.

```php
$line->stepBack($ticket->id, places: 3, now: $now);   // "Let three parties pass me"
```

Un recul ne fait jamais passer un billet devant quelqu'un. Il est refusé par `InvalidTransition` quand le billet a déjà
reculé `maxStepsBack` fois — 1 par défaut, 0 pour ne jamais le permettre —, quand sa fenêtre de retour a pris fin, même
avant que `expire()` ait tourné, et pour un billet en attente derrière lequel personne n'attend. Un billet manqué remis
ensuite dans la file revient à la place où il a reculé.

Avec des groupes d'embarquement, un billet qui passe derrière un groupe de visiteurs dont le groupe d'embarquement n'est
pas encore ouvert attend cette ouverture : dites-le au visiteur, ou offrez moins de places.

## Le service et le départ

`Line::serve($id, $now)` marque un billet servi quand le visiteur vient. Un billet en attente peut être servi sans
appel, à un moment calme. `Line::leave($id, $now)` retire de la file un billet en attente ou appelé : le visiteur a
abandonné, ou le personnel a retiré le billet.

## Les états

| De | Étape | À |
|---|---|---|
| En attente | `callNext()`, `call()` | Appelé |
| En attente, Appelé | `serve()` | Servi |
| En attente, Appelé | `leave()` | Parti |
| En attente, Appelé | `stepBack()` | En attente |
| Appelé | `expire()`, après la fenêtre | Manqué |
| Manqué | `requeue()` | En attente |

Toute autre étape lève `InvalidTransition`, dont le `status` est l'état actuel du billet. Un identifiant que la file
ne tient pas lève `InvalidInput` ; `has()` le dit d'abord.

## Lire la file

| Méthode | Donne |
|---|---|
| `ticket($id)` | Le billet. |
| `position($id)` | Sa place parmi les billets en attente, à partir de 1, ou null s'il n'attend pas. |
| `tickets()` | Chaque billet, dans l'ordre d'appel : par numéro, sauf les billets qui ont reculé. |
| `withStatus($status)` | Les billets d'un état, dans l'ordre : les appelés pour un écran d'appel. |
| `waitingPeople()` | Les personnes des billets en attente. |
| `isOpen()`, `openGroup()`, `version()` | L'état de la file. |
