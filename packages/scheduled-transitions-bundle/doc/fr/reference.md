<!-- phil-dev source-sha256=78eaeabe21ea32672fceaf6e18d4a376f80c623143709f2a9b11e222a0ce17c3 -->
# Référence

| Type | Sorte | Rôle |
|---|---|---|
| `PhilScheduledTransitionsBundle` | `final class`, `AbstractBundle` | Alias `phil_scheduled_transitions` ; `HANDLER_TAG`, `RESOLVER_TAG` |
| `Domain\Model\ScheduledTransition` | entité | Une transition, son moment et ses tentatives |
| `Domain\Transition\TransitionStatus` | enum | En attente, faite, échouée, annulée, périmée |
| `Phil\Resource\ResourceReference` | `final readonly class`, de `phil/resource` | Une sorte et un identifiant |
| `Domain\Exception\SchedulerException`, `InvalidSchedule`, `NoHandler`, `StaleTransition` | exceptions | Tout ce que lance le bundle ; un gestionnaire lance `StaleTransition` pour une transition qui ne s'applique plus |
| `Domain\Repository\ScheduledTransitionRepository` | interface | Le port |
| `Application\Scheduler` | `final readonly class` | Planifier, annuler, exécuter ; les lots |
| `Application\BatchEntry` | `final readonly class` | Une transition d'un lot |
| `Application\TransitionHandler` | interface | Applique les transitions |
| `Application\RunReport` | `final readonly class` | Ce qu'a fait une exécution |
| `Infrastructure\Doctrine\DoctrineScheduledTransitionRepository` | dépôt | Le port sur Doctrine ORM |
| `Infrastructure\Doctrine\BinaryKeysListener` | écouteur | Les clés de `phil_scheduled_transition` en `utf8mb4_bin` sur MySQL et MariaDB, au `loadClassMetadata` de l'ORM ([installation.md](installation.md#collation-des-clés)) |
| `Infrastructure\Workflow\WorkflowTransitionHandler`, `SubjectResolver`, `Subject` | gestionnaire | Par `symfony/workflow` |
| `Infrastructure\Scheduler\TransitionsSchedule`, `RunDueTransitions`, `RunDueTransitionsHandler` | calendrier, message | Symfony Scheduler |
| `Infrastructure\Console\RunTransitionsCommand` | commande de console | `phil:scheduled-transitions:run` |
