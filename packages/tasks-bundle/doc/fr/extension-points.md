<!-- phil-dev source-sha256=5bd1063b57b4568eb724ed272cabb96d16f7e1d60631aa13220a7c7e57199c2d -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son journal des modifications dit comment.

| Pour | Faites |
|---|---|
| Dire qui fait partie d'une équipe et qui la gère | Implémentez `TeamPolicyInterface` et nommez le service dans `phil_tasks.policy` |
| Garder les tableaux et les tâches ailleurs | Implémentez `TaskRepositoryInterface` et faites-en l'alias de votre service |
| Avertir un responsable, remercier un bénévole, nourrir un fil d'activité | Écoutez les événements du bundle |
| Borner les cibles auxquelles les tâches se lient | Listez-les dans `phil_tasks.target_types` |

## La politique

```php
use Phil\TasksBundle\Application\Contract\TeamPolicyInterface;

final readonly class TeamPolicy implements TeamPolicyInterface
{
    public function __construct(private Teams $teams)
    {
    }

    public function canSee(string $member, string $team): bool
    {
        return $this->teams->isMember($team, $member);
    }

    public function canManage(string $member, string $team): bool
    {
        return $this->teams->isLead($team, $member);
    }
}
```

`canSee()` décide qui voit les tableaux de l'équipe, travaille à leurs tâches et peut s'en voir confier une ;
`canManage()`, qui crée les tableaux, change leurs colonnes et les archive. La politique est consultée à chaque appel :
un membre qui quitte l'équipe ne voit plus ses tableaux, et ses tâches sortent de la liste de ses propres tâches.

## Les événements

Chaque événement ne porte que des identifiants, et est envoyé une fois le changement enregistré.

| Événement | Quand |
|---|---|
| `BoardCreated` | Un tableau a été créé pour une équipe. |
| `TaskCreated` | Une tâche a été créée. |
| `TaskMoved` | Une tâche est passée à une autre colonne. |
| `TaskAssigned`, `TaskUnassigned` | Un responsable a été ajouté à une tâche, ou retiré. |
| `AssigneeFinished` | Un responsable a fini sa part d'une tâche. |
| `TaskCompleted` | Une tâche est faite. |
| `TaskReopened` | Une tâche faite a été rouverte. |
| `TaskRecurred` | Une tâche qui se répète a été faite et sa prochaine occurrence créée. |
| `TaskRemoved` | Une tâche a été retirée. |

## Le magasin

`TaskRepositoryInterface` lit ce qui est gardé à chaque appel et écrit chaque tableau et chaque tâche sous condition de
la révision à laquelle il a été lu. Un magasin à vous passe `RepositoryContract`, le contrat de tests des deux magasins
du bundle, en l'étendant.
