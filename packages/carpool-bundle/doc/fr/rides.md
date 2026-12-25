<!-- phil-dev source-sha256=46618499e5b4b224a7106c5cbb4725e33c2f3995279b559939dea8bc9b6e4aff -->
# Trajets

## L'événement

`CarpoolEvents::save()` ouvre le covoiturage d'un événement sous l'identifiant que votre application lui donne — lettres,
chiffres, `.`, `_` et `-`, 64 au plus —, ou modifie l'événement. Appelez-la de nouveau quand son nom ou ses dates
changent : les trajets restent tels quels, et chaque personne au volant change l'heure des siens.

Un aller part à compter d'une semaine avant l'événement et jusqu'à sa fin ; un retour, de son début jusqu'à une semaine
après.

## Offrir

`Rides::offer()` prend un `RideOffer` ; `Rides::offerBothWays()` en prend deux, et les trajets pointent l'un vers
l'autre.

| Valeur | Bornes | Qui la lit |
|---|---|---|
| Départ | Dans l'avenir, autour de l'événement | Tous les participants |
| Endroit : un quartier, une ville | 120 caractères | Tous les participants |
| Point de rencontre | 500 caractères | La personne au volant et les passagers acceptés |
| Places | 1 à `max_seats` | Tous les participants |
| Kilomètres, un sens seulement | 1 à 10 000 | Tous les participants |
| Contribution par place | Voir [les frais](#les-frais) | Tous les participants |
| Ce que la voiture offre, dans une liste fermée | — | Tous les participants |

Une personne offre au plus 10 trajets pour un événement, qui en contient au plus 1 000.

`Rides::change()` remplace l'offre. Une fois des passagers acceptés, les places ne descendent jamais sous celles qui sont
prises et la contribution ne monte jamais. `Rides::cancel()` supprime le trajet et ses demandes ; le trajet dans l'autre
sens reste.

## Demander et répondre

| Appel | Par | Effet |
|---|---|---|
| `Seats::ask()` | Le passager | Demande des places ; avec `bothWays: true`, dans l'autre sens aussi, ou dans aucun |
| `Seats::accept()` | La personne au volant | Donne les places, sauf si le passager est [tenu à l'écart](privacy.md#les-membres-qui-se-sont-bloqués) de quelqu'un dans la voiture |
| `Seats::decline()` | La personne au volant | Refuse, ou reprend les places ; le passager ne redemande pas ce trajet |
| `Seats::reconsider()` | La personne au volant | Annule le refus : la demande attend de nouveau une réponse, et personne n'est prévenu d'ici là |
| `Seats::withdraw()` | Le passager | Retire la demande, ou rend les places |

Une demande ne retient aucune place. À l'acceptation, les places sont comptées sous le verrou de l'événement : une place
n'est jamais donnée deux fois, et une personne n'a jamais de places dans deux trajets du même sens. Ses autres demandes
dans ce sens sont supprimées. Un passager a au plus 10 demandes sans réponse pour un événement.

Un refus est un `InputRefused`, dont `refusal` nomme la règle et sa traduction. Ce qu'un membre ne peut pas voir est un
`NotFound`, comme ce qui n'existe pas.

## Les frais

Un trajet coûte au plus ses kilomètres au taux `cost_sharing.rate_per_km`, divisés entre toutes les personnes à bord :
celle au volant garde une part aussi grande que celle de chaque place. Pour 140 km à 0,54 et 3 places, cela fait 75,60
pour quatre personnes, donc au plus 18,90 par place. Le plafond compte chaque place offerte, prise ou non : une voiture
pleine ne demande jamais plus que ce que le taux permet.

`CostSharing::ceilingPerSeat()` donne ce montant. Les kilomètres sont ceux que déclare la personne au volant ; rien ne
les vérifie. Les montants sont indicatifs : les passagers règlent entre eux et elle, et le bundle ne prend aucun
paiement.

## La recherche

`CarpoolBoard::search()` donne les trajets encore à partir qui ont assez de places, par page, le premier départ d'abord.
Avec un endroit, les plus proches viennent en premier : ceux dont l'endroit contient les mots tapés, puis les autres par
distance quand un `geocoder` est configuré, puis ceux dont le lieu est inconnu.

Le géocodeur reçoit l'endroit tapé par la personne au volant, par celle qui attend et par celle qui cherche. Choisissez-en
un que nomme votre politique de confidentialité. S'il ne répond pas, l'endroit garde seulement son nom.
