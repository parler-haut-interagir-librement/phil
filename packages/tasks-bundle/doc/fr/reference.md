<!-- phil-dev source-sha256=74afe538239b3b603506cebe1be3ebc6026ea3873791c0c4c59678406d41141c -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Phil\TasksBundle\PhilTasksBundle` | Le bundle : sa configuration `phil_tasks` et ses services. |
| `Phil\TasksBundle\Application\Boards` | Les tableaux d'une équipe : créer, obtenir, lister, renommer, ajouter, renommer, limiter, déplacer et retirer une colonne, archiver, désarchiver. Service public. |
| `Phil\TasksBundle\Application\Tasks` | Les tâches : créer, obtenir, modifier, planifier, répéter, déplacer, confier, retirer un responsable, finir, terminer, rouvrir, retirer. Service public. |
| `Phil\TasksBundle\Application\TaskDetails` | Les liens d'une tâche et sa liste de vérification. Service public. |
| `Phil\TasksBundle\Application\TaskViews` | Le tableau, le calendrier, les tâches d'un membre, les tâches d'une cible. Service public. |
| `Phil\TasksBundle\Application\TaskMaintenance` | Cibles retirées et renommées, export et effacement d'un membre. Service public. |
| `Phil\TasksBundle\Application\BoardView` | Un tableau, ses colonnes et leurs tâches, et si une colonne est pleine. |
| `Phil\TasksBundle\Application\Contract\TeamPolicyInterface` | Qui fait partie d'une équipe, qui la gère. |
| `Phil\TasksBundle\Domain\Model\Board` | Un tableau : équipe, nom, fuseau horaire, colonnes, créateur, archive, révision. Table `phil_tasks_boards`. |
| `Phil\TasksBundle\Domain\Model\Task` | Une tâche : colonne et place, titre, description, échéance, règle, responsables, liens, liste de vérification, fin, révision. Table `phil_tasks_tasks`. |
| `Phil\TasksBundle\Domain\ValueObject\Column` | Une colonne : nom, limite de travail en cours, faite ou non. |
| `Phil\TasksBundle\Domain\ValueObject\Target` | Une cible : un type et un identifiant, et sa clé `type:id`. |
| `Phil\TasksBundle\Domain\ValueObject\Link` | Le lien d'une tâche vers une cible, avec son libellé et le moment où la cible a été retirée. |
| `Phil\TasksBundle\Domain\ValueObject\ChecklistItem` | Un élément d'une liste de vérification et le moment où il a été coché. |
| `Phil\TasksBundle\Domain\Contract\TaskRepositoryInterface` | Où les tableaux et les tâches sont gardés. |
| `Phil\TasksBundle\Domain\Identifier` | Les règles et les bornes des valeurs que garde le paquet. |
| `Phil\TasksBundle\Domain\Event\BoardCreated` | Un tableau a été créé. |
| `Phil\TasksBundle\Domain\Event\TaskCreated` | Une tâche a été créée. |
| `Phil\TasksBundle\Domain\Event\TaskMoved` | Une tâche est passée à une autre colonne. |
| `Phil\TasksBundle\Domain\Event\TaskAssigned` | Un responsable a été ajouté à une tâche. |
| `Phil\TasksBundle\Domain\Event\TaskUnassigned` | Un responsable a été retiré d'une tâche. |
| `Phil\TasksBundle\Domain\Event\AssigneeFinished` | Un responsable a fini sa part. |
| `Phil\TasksBundle\Domain\Event\TaskCompleted` | Une tâche est faite. |
| `Phil\TasksBundle\Domain\Event\TaskReopened` | Une tâche faite a été rouverte. |
| `Phil\TasksBundle\Domain\Event\TaskRecurred` | La prochaine occurrence d'une tâche qui se répète a été créée. |
| `Phil\TasksBundle\Domain\Event\TaskRemoved` | Une tâche a été retirée. |
| `Phil\TasksBundle\Domain\Exception\TasksExceptionInterface` | Chaque exception du paquet. |
| `Phil\TasksBundle\Domain\Exception\InvalidTask` | Une valeur enfreint les règles du paquet. |
| `Phil\TasksBundle\Domain\Exception\BoardNotFound` | Aucun tableau de cet identifiant que le membre voit. |
| `Phil\TasksBundle\Domain\Exception\TaskNotFound` | Aucune tâche de cet identifiant que le membre voit. |
| `Phil\TasksBundle\Domain\Exception\ColumnNotFound` | Le tableau n'a aucune colonne de cet identifiant. |
| `Phil\TasksBundle\Domain\Exception\NotAllowed` | La politique refuse ce que le membre a demandé. |
| `Phil\TasksBundle\Domain\Exception\LimitReached` | Les tableaux d'une équipe, les tâches d'un tableau, ou la limite d'une colonne. |
| `Phil\TasksBundle\Domain\Exception\ConcurrentChange` | Un autre changement est passé avant ; rien n'a été écrit. |
| `Phil\TasksBundle\Infrastructure\Doctrine\DbalTaskRepository` | Le magasin dans Doctrine DBAL. |
| `Phil\TasksBundle\Infrastructure\Doctrine\TaskTables` | Les quatre tables, ajoutées à un schéma DBAL. |
| `Phil\TasksBundle\Infrastructure\Doctrine\TaskSchemaListener` | Ajoute les tables au schéma que génère l'ORM. |
| `Phil\TasksBundle\Infrastructure\Memory\InMemoryTaskRepository` | Le magasin en mémoire, pour les tests. |
| `Phil\TasksBundle\Infrastructure\Policy\OpenTeamPolicy` | La politique par défaut : chaque membre fait partie de chaque équipe et la gère. |
| `Phil\TasksBundle\Infrastructure\Privacy\TasksPrivacy` | Avec `phil/privacy-bundle` : l'export et l'effacement d'un membre, module `tasks`. |
