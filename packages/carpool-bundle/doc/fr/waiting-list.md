<!-- phil-dev source-sha256=3ebadb40562d1b14811bf965890f7f26075380c05501205f11bb6fff15f61645 -->
# La liste d'attente

Une personne qui ne trouve aucun trajet peut demander à être sur la liste que lit l'équipe de l'événement. Personne n'y
est mis sans l'avoir demandé : `WaitingList::join()` s'appelle pour le membre qui l'a choisi, et la page dit qui lira ce
qu'il donne.

| Gardé | Qui le lit |
|---|---|
| Qui attend, depuis quand | La personne et l'équipe |
| Le sens | La personne et l'équipe |
| L'endroit : un quartier, une ville | La personne et l'équipe |
| Combien de places | La personne et l'équipe |

Les autres participants ne voient jamais la liste. La personne au volant lit un seul nombre sur la page de son trajet :
combien de gens attendent dans ce sens, sans nom ni endroit. La liste contient au plus 1 000 personnes par événement, chacune une seule fois par sens ; une nouvelle inscription change l'endroit et les places.

## Proposer une place

1. L'équipe choisit un trajet qui a assez de places : `WaitingList::propose()`. La page énumère les plus proches d'abord.
2. La personne confirme, sur la page du trajet ou avec `Seats::ask()`, ou refuse la proposition avec
   `Seats::withdraw()`. D'ici là, la personne au volant ne voit rien.
3. La personne au volant accepte ou refuse, comme pour toute demande.

Quand l'équipe ne peut pas proposer un trajet à quelqu'un, le message ne dit pas pourquoi : une demande déjà faite, un
refus au volant et un blocage entre deux membres se lisent de la même façon.

## Quitter la liste

`WaitingList::leave()` retire la personne, avec les propositions auxquelles elle n'a pas répondu. Une acceptation, dans le
trajet proposé ou dans un autre, la retire d'elle-même, pour ce sens seulement.

Une personne qui perd sa place plus tard n'est pas remise sur la liste : elle choisit de s'y réinscrire.
