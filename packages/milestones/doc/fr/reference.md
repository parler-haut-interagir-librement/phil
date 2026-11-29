<!-- phil-dev source-sha256=00ea059badf34a6abe21c86f995b89972e385610e560189315514d77bc62a12b -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Goal` | Un compteur et ses jalons : avancer, le déblocage d'un administrateur, la progression. |
| `Milestone` | Un seuil d'un but : sa façon de se débloquer, sa visibilité et la durée de sa récompense. |
| `CounterKind` | Ce qu'un but compte : un montant, des personnes, le jour, ou une valeur saisie. |
| `Counter` | Le jour d'un but, calculé depuis son début. |
| `Unlock` | Automatique ou par administration. |
| `Visibility` | Publié, ou caché jusqu'au déblocage. |
| `RewardTerm` | Gardée après la fermeture du but, ou jusqu'à la fermeture. |
| `Unlocks` | Les jalons débloqués et leur moment, la fermeture, et leur texte conservé. |
| `Advance` | Les déblocages à conserver et les événements d'un changement. |
| `MilestoneUnlocked` | L'événement d'un jalon débloqué, avec des identifiants seulement. |
| `Progress` | Où en est un but : atteints, débloqués, en attente d'approbation, visibles, prochain, récompenses. |
| `ProductionThreshold` | Un article fabriqué seulement si assez de commandes arrivent avant une échéance. |
| `ProductionStatus` | Ouvert, confirmé ou annulé. |
| `Exception\MilestonesExceptionInterface` | Chaque exception du paquet. |
| `Exception\InvalidMilestone` | Une valeur hors de ses bornes. |
| `Exception\InvalidUnlock` | Un déblocage que la bibliothèque refuse, ou des déblocages conservés qui ne se relisent pas. |

Le constructeur de `Progress` et la méthode statique `Milestone::checkId()` sont marqués `@internal` :
`Goal::progress()` construit une progression, et la méthode vérifie les identifiants que prennent les types publics.
