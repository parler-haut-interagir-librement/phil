<!-- phil-dev source-sha256=c0e0ecdf1920fe28bf3d47d3ca71810b3677402be378d01c072d9656a57b9b33 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Décider qui crée un groupe | Implémentez `Phil\GroupsBundle\Application\Contract\GroupCreationPolicyInterface` — retournez null pour permettre, une raison pour refuser : une chaîne montrée telle quelle, ou un `TranslatableInterface`, comme `CreationRefusal`, dit dans la langue de la page — et nommez le service dans `creation.policy`. |
| Ouvrir la création à tous les membres | Réglez `creation.privilege: ~`. |
| Garder les groupes ailleurs que dans Doctrine | Créez un alias de `Phil\GroupsBundle\Domain\Contract\GroupRepositoryInterface` et de `MeetingRepositoryInterface` vers vos propres services. |
| Ajouter des modules aux groupes | Déclarez des `Phil\Spaces\ModuleDefinition` du genre `group` dans le registre de l'application ; leurs permissions nomment les rôles `organizer`, `co_organizer` et `member`. |
| Donner un onglet aux rencontres | Passez un `Phil\Spaces\Tab` à `GroupModules::meetings()`. |
| Réagir à un changement | Écoutez `GroupCreated`, `GroupDeleted`, `GroupOrphaned`, `MembershipChanged`, `MeetingScheduled`, `MeetingCancelled` ou `AttendanceRecorded` ; chacun ne porte que des identifiants, de sorte qu'un écouteur lit le reste auprès des services. |
| Afficher la page | Rendez `@PhilGroups/group.html.twig` et `directory.html.twig` depuis vos contrôleurs, ou lisez `GroupPages::page()`, `members()`, `requests()` et `directory()` dans vos propres gabarits ; voyez [Gabarits](templates.md). |

Les noms du genre `group`, du module `meetings`, de ses permissions et des rôles font partie du comportement que le
CHANGELOG signale.
