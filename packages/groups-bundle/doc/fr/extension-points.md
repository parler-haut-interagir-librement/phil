<!-- phil-dev source-sha256=88f4eccc43f7f9970cdecc356ace28912216793749b1f7bc090b5f628599ec1a -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Décider qui crée un groupe | Implémentez `Phil\GroupsBundle\Application\Contract\GroupCreationPolicyInterface` — retournez null pour permettre, une raison pour refuser — et nommez le service dans `creation.policy`. |
| Ouvrir la création à tous les membres | Réglez `creation.privilege: ~`. |
| Garder les groupes ailleurs que dans Doctrine | Créez un alias de `Phil\GroupsBundle\Domain\Contract\GroupRepositoryInterface` et de `MeetingRepositoryInterface` vers vos propres services. |
| Ajouter des modules aux groupes | Déclarez des `Phil\Spaces\ModuleDefinition` du genre `group` dans le registre de l'application ; leurs permissions nomment les rôles `organizer`, `co_organizer` et `member`. |
| Donner un onglet aux rencontres | Passez un `Phil\Spaces\Tab` à `GroupModules::meetings()`. |
| Réagir à un changement | Écoutez `GroupCreated`, `GroupDeleted`, `GroupOrphaned`, `MembershipChanged`, `MeetingScheduled`, `MeetingCancelled` ou `AttendanceRecorded` ; chacun ne porte que des identifiants, de sorte qu'un écouteur lit le reste auprès des services. |
| Afficher la page | Rendez `@PhilGroups/group.html.twig` et `directory.html.twig` depuis vos contrôleurs, ou lisez `GroupPages::page()`, `members()`, `requests()` et `directory()` dans vos propres gabarits ; voyez [Gabarits](templates.md). |

Les noms du genre `group`, du module `meetings`, de ses permissions et des rôles font partie du comportement que le
CHANGELOG signale.
