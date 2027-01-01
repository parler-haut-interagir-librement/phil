<!-- phil-dev source-sha256=647d5d44a70e396ac54293367d9656d826fea4675e04d5278cdacfb89c799ba1 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Phil\GroupsBundle\PhilGroupsBundle` | Le bundle : sa configuration `phil_groups`, ses services et son mapping Doctrine. |
| `Phil\GroupsBundle\Application\Groups` | Créer, réviser, supprimer des groupes ; chaque changement d'adhésion ; rôles et permissions ; oublier une personne. |
| `Phil\GroupsBundle\Application\Meetings` | Planifier, replanifier et annuler des rencontres ; occurrences ; présences. |
| `Phil\GroupsBundle\Application\GroupPages` | La page d'un groupe, ses membres, ses demandes et le répertoire. |
| `Phil\GroupsBundle\Application\GroupPage` | La page d'un groupe telle qu'une personne la voit. |
| `Phil\GroupsBundle\Application\GroupModules` | Le genre `group`, le module `meetings` et ses permissions. |
| `Phil\GroupsBundle\Application\Contract\GroupCreationPolicyInterface` | Qui peut créer un groupe. |
| `Phil\GroupsBundle\Application\CreationRefusal` | Pourquoi un membre ne peut pas créer de groupe, en anglais pour les journaux et dans la langue de la page. |
| `Phil\GroupsBundle\Domain\Model\Group` | Un groupe, gardé dans `phil_groups_group`. |
| `Phil\GroupsBundle\Domain\Model\Membership` | Une demande, une invitation ou une adhésion active avec son rôle, gardée dans `phil_groups_membership`. |
| `Phil\GroupsBundle\Domain\Model\Meeting` | Une rencontre, unique ou récurrente, gardée dans `phil_groups_meeting`. |
| `Phil\GroupsBundle\Domain\Model\Attendance` | Si un membre est venu à une occurrence, gardé dans `phil_groups_attendance`. |
| `Phil\GroupsBundle\Domain\ValueObject\Occurrence` | Une occurrence d'une rencontre, son début, sa fin et sa clé. |
| `Phil\GroupsBundle\Domain\Enum\Visibility` | Publique, non répertoriée, privée ou secrète. |
| `Phil\GroupsBundle\Domain\Enum\JoinPolicy` | Ouverte, sur demande ou sur invitation. |
| `Phil\GroupsBundle\Domain\Enum\GroupRole` | Organisateur, coorganisateur ou membre. |
| `Phil\GroupsBundle\Domain\Enum\MembershipStatus` | Demandée, invitée ou active. |
| `Phil\GroupsBundle\Domain\Enum\MembershipChange` | Ce qui est arrivé à une adhésion, dans `MembershipChanged`. |
| `Phil\GroupsBundle\Domain\GroupAccess` | Si une personne voit la fiche et le contenu d'un groupe. |
| `Phil\GroupsBundle\Domain\Identifier` | Les règles et les bornes des valeurs que le paquet garde. |
| `Phil\GroupsBundle\Domain\Contract\GroupRepositoryInterface` | Où sont gardés les groupes et les adhésions. |
| `Phil\GroupsBundle\Domain\Contract\MeetingRepositoryInterface` | Où sont gardées les rencontres et les présences. |
| `Phil\GroupsBundle\Domain\Event\GroupCreated`, `GroupDeleted`, `GroupOrphaned` | Un groupe a été créé, supprimé, ou laissé sans organisateur. |
| `Phil\GroupsBundle\Domain\Event\MembershipChanged` | Une adhésion a changé. |
| `Phil\GroupsBundle\Domain\Event\MeetingScheduled`, `MeetingCancelled`, `AttendanceRecorded` | Une rencontre a été planifiée ou changée, annulée, ou ses présences consignées. |
| `Phil\GroupsBundle\Domain\Exception\GroupsExceptionInterface` | Chaque exception du paquet. |
| `Phil\GroupsBundle\Domain\Exception\InvalidGroup` | Une valeur enfreint sa règle ou sa borne. |
| `Phil\GroupsBundle\Domain\Exception\GroupNotFound`, `MeetingNotFound` | Introuvable, ou caché à la personne qui demande. |
| `Phil\GroupsBundle\Domain\Exception\ActionNotAllowed` | La personne n'a pas le rôle, la permission ou le niveau. |
| `Phil\GroupsBundle\Domain\Exception\MembershipRefused` | L'adhésion ne peut pas changer de cette façon. |
| `Phil\GroupsBundle\Domain\Exception\LastOrganizer` | Le changement laisserait le groupe sans organisateur. |
| `Phil\GroupsBundle\Domain\Exception\SlugTaken` | Un autre groupe porte ce slug. |
| `Phil\GroupsBundle\Infrastructure\Doctrine\DoctrineGroupRepository`, `DoctrineMeetingRepository` | Les dépôts Doctrine. |
| `Phil\GroupsBundle\Infrastructure\Doctrine\BinaryKeysListener` | Les identifiants en `utf8mb4_bin` sur MySQL et MariaDB, à l'événement `loadClassMetadata` de l'ORM. |
| `Phil\GroupsBundle\Infrastructure\Memory\InMemoryGroupRepository`, `InMemoryMeetingRepository` | Les dépôts en mémoire, pour les tests et les scripts. |
| `Phil\GroupsBundle\Infrastructure\Policy\TrustLevelCreationPolicy` | Création ouverte par un privilège de l'échelle de confiance. |
| `Phil\GroupsBundle\Infrastructure\Policy\OpenCreationPolicy` | Création ouverte à tous les membres. |
| `Phil\GroupsBundle\Infrastructure\Privacy\GroupsPrivacy` | Avec `phil/privacy-bundle` : l'export et l'effacement d'une personne, module `groups`. |
| `Phil\GroupsBundle\Infrastructure\Http\GroupsController` | Les pages : l'annuaire, la page d'un groupe, ses formulaires. |
| `Phil\GroupsBundle\Infrastructure\Http\GroupForm` | La saisie du formulaire d'un groupe, et la règle qu'enfreint chaque champ refusé. |
| `Phil\GroupsBundle\Infrastructure\Http\FormError` | Pourquoi un champ a été refusé : un message et ses paramètres. |
